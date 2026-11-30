<?php

namespace App\Service;

use Psr\Log\LoggerInterface;

/**
 * HTTP client for the read-only PAFAR Correos API (https://pafar.net/api-correos/index.php).
 */
class CorreosApiService
{
    private const MAX_RETRIES = 2;
    private const RETRY_DELAYS_US = [200000, 500000];

    private string $apiUrl;
    private string $apiToken;
    private LoggerInterface $logger;

    public function __construct(string $apiUrl, string $apiToken, LoggerInterface $logger)
    {
        $this->apiUrl = trim($apiUrl);
        $this->apiToken = trim($apiToken);
        $this->logger = $logger;
    }

    /**
     * Lists contact form messages from ?r=mensajes.
     */
    public function listMessages(array $filters = []): array
    {
        $query = ['r' => 'mensajes'];

        if (!empty($filters['sitio'])) {
            $query['sitio'] = (string) $filters['sitio'];
        }
        if (!empty($filters['tipo'])) {
            $query['tipo'] = (string) $filters['tipo'];
        }
        if (!empty($filters['desde'])) {
            $query['desde'] = (string) $filters['desde'];
        }
        if (!empty($filters['hasta'])) {
            $query['hasta'] = (string) $filters['hasta'];
        }
        if (isset($filters['desde_id']) && (int) $filters['desde_id'] > 0) {
            $query['desde_id'] = (int) $filters['desde_id'];
        }
        if (!empty($filters['q'])) {
            $query['q'] = mb_substr(trim((string) $filters['q']), 0, 100);
        }
        if (isset($filters['page'])) {
            $query['page'] = max(1, (int) $filters['page']);
        }
        if (isset($filters['per_page'])) {
            $query['per_page'] = min(100, max(1, (int) $filters['per_page']));
        }

        $result = $this->requestJson($query);

        return [
            'data' => isset($result['data']) && is_array($result['data']) ? $result['data'] : [],
            'meta' => isset($result['meta']) && is_array($result['meta']) ? $result['meta'] : [],
        ];
    }

    /**
     * Retrieves full details for a single message via ?r=mensaje&id=N.
     */
    public function getMessage(int $correoId): array
    {
        $result = $this->requestJson([
            'r'  => 'mensaje',
            'id' => $correoId,
        ]);

        if (!isset($result['data']) || !is_array($result['data'])) {
            throw new CorreosApiException('Respuesta incompleta del API de Correos al consultar el detalle.', 502);
        }

        return $result['data'];
    }

    /**
     * Downloads an attachment binary via ?r=adjunto&id=N.
     *
     * @return array{content: string, contentType: string, filename: ?string, contentLength: ?int}
     */
    public function downloadAttachment(int $adjuntoId): array
    {
        $response = $this->executeWithRetries([
            'r'  => 'adjunto',
            'id' => $adjuntoId,
        ], true);

        $headers = $response['headers'];
        $contentType = isset($headers['content-type']) && $headers['content-type'] !== ''
            ? $headers['content-type']
            : 'application/octet-stream';

        // Strip parameters like "; charset=..." if any unexpected value comes back
        if (strpos($contentType, ';') !== false) {
            $parts = explode(';', $contentType, 2);
            $contentType = trim($parts[0]);
        }

        $filename = null;
        if (!empty($headers['content-disposition'])) {
            $filename = $this->extractFilenameFromDisposition($headers['content-disposition']);
        }

        $contentLength = isset($headers['content-length']) && is_numeric($headers['content-length'])
            ? (int) $headers['content-length']
            : strlen($response['body']);

        return [
            'content'       => $response['body'],
            'contentType'   => $contentType,
            'filename'      => $filename,
            'contentLength' => $contentLength,
        ];
    }

    private function requestJson(array $queryParams): array
    {
        $response = $this->executeWithRetries($queryParams, false);

        $decoded = json_decode($response['body'], true);
        if (!is_array($decoded)) {
            $this->logger->error('Correos API returned invalid JSON.', [
                'http_code' => $response['httpCode'],
                'route'     => $queryParams['r'] ?? 'unknown',
            ]);
            throw new CorreosApiException('Error al procesar la respuesta del API de Correos.', 502);
        }

        return $decoded;
    }

    private function executeWithRetries(array $queryParams, bool $expectBinary): array
    {
        $this->assertConfigured();

        $url = $this->buildUrl($queryParams);
        $attempt = 0;

        while (true) {
            try {
                return $this->performCurlRequest($url, $expectBinary);
            } catch (CorreosApiException $e) {
                $status = $e->getHttpStatus();
                $shouldRetry = $status >= 500 && $attempt < self::MAX_RETRIES;

                if (!$shouldRetry) {
                    throw $e;
                }

                usleep(self::RETRY_DELAYS_US[$attempt]);
                $attempt++;
            }
        }
    }

    private function performCurlRequest(string $url, bool $expectBinary): array
    {
        $ch = curl_init();
        if ($ch === false) {
            throw new CorreosApiException('No se pudo inicializar el cliente HTTP.', 503);
        }

        $capturedHeaders = [];

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, $expectBinary ? 25 : 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->apiToken,
            'Accept: ' . ($expectBinary ? '*/*' : 'application/json'),
        ]);
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($curl, $headerLine) use (&$capturedHeaders) {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $name = strtolower(trim($parts[0]));
                $value = trim($parts[1]);
                $capturedHeaders[$name] = $value;
            }
            return $len;
        });

        $body = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            $this->logger->error('cURL transport error communicating with Correos API.', [
                'error' => $curlError,
            ]);
            throw new CorreosApiException('Error de conexión con el API de Correos: ' . $curlError, 503);
        }

        if ($httpCode >= 400) {
            $decodedError = json_decode($body, true);
            $apiError = is_array($decodedError) && isset($decodedError['error'])
                ? (string) $decodedError['error']
                : null;

            $this->logger->warning('Correos API returned HTTP error.', [
                'http_code' => $httpCode,
                'api_error' => $apiError,
            ]);

            if ($httpCode === 401) {
                throw new CorreosApiException('Autenticación rechazada por el API de Correos.', 401, $apiError);
            }
            if ($httpCode === 404) {
                throw new CorreosApiException('Recurso no encontrado en el API de Correos.', 404, $apiError);
            }
            if ($httpCode === 405) {
                throw new CorreosApiException('Método no permitido por el API de Correos.', 405, $apiError);
            }

            throw new CorreosApiException(
                'El API de Correos respondió con error HTTP ' . $httpCode . '.',
                $httpCode >= 500 ? $httpCode : 502,
                $apiError
            );
        }

        return [
            'httpCode' => $httpCode,
            'headers'  => $capturedHeaders,
            'body'     => (string) $body,
        ];
    }

    private function assertConfigured(): void
    {
        if (
            $this->apiUrl === '' ||
            $this->apiToken === '' ||
            $this->apiToken === 'correos_api_token'
        ) {
            throw new CorreosApiException('Las credenciales del API de Correos no están configuradas correctamente.', 500, 'not_configured');
        }
    }

    private function buildUrl(array $queryParams): string
    {
        $separator = strpos($this->apiUrl, '?') !== false ? '&' : '?';
        return $this->apiUrl . $separator . http_build_query($queryParams);
    }

    private function extractFilenameFromDisposition(string $disposition): ?string
    {
        if (preg_match("/filename\\*=UTF-8''([^;\\r\\n]+)/i", $disposition, $matches)) {
            return rawurldecode(trim($matches[1], "\"' "));
        }
        if (preg_match('/filename="([^"]+)"/i', $disposition, $matches)) {
            return $matches[1];
        }
        if (preg_match('/filename=([^;\\r\\n]+)/i', $disposition, $matches)) {
            return trim($matches[1], "\"' ");
        }

        return null;
    }
}
