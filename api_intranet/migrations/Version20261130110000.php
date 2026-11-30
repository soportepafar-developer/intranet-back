<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates solicitudes and solicitud_eventos tables for contact/service request management.
 */
final class Version20261130110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create solicitudes and solicitud_eventos tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE solicitudes (id INT AUTO_INCREMENT NOT NULL, responsable_id INT DEFAULT NULL, correo_id INT NOT NULL, sitio VARCHAR(20) NOT NULL, tipo VARCHAR(30) NOT NULL, asunto VARCHAR(255) DEFAULT NULL, nombre VARCHAR(255) NOT NULL, correo VARCHAR(255) NOT NULL, telefono VARCHAR(100) DEFAULT NULL, extracto LONGTEXT DEFAULT NULL, mensaje LONGTEXT DEFAULT NULL, datos_extra JSON DEFAULT NULL COMMENT \'(DC2Type:json)\', correo_enviado TINYINT(1) DEFAULT 1 NOT NULL, error_envio LONGTEXT DEFAULT NULL, creado_en DATETIME NOT NULL, n_adjuntos INT DEFAULT 0 NOT NULL, adjuntos JSON DEFAULT NULL COMMENT \'(DC2Type:json)\', detalle_cargado TINYINT(1) DEFAULT 0 NOT NULL, estado VARCHAR(20) DEFAULT \'Nuevo\' NOT NULL, categoria VARCHAR(20) DEFAULT \'CLIENTE\' NOT NULL, clasificacion VARCHAR(30) DEFAULT \'Lead\' NOT NULL, limite_dias SMALLINT DEFAULT 2 NOT NULL, atendido_en DATETIME DEFAULT NULL, intranet_notificada TINYINT(1) DEFAULT 0 NOT NULL, updated_at DATETIME DEFAULT NULL, UNIQUE INDEX uniq_solicitudes_correo_id (correo_id), INDEX idx_solicitudes_estado (estado), INDEX idx_solicitudes_categoria (categoria), INDEX idx_solicitudes_sitio (sitio), INDEX idx_solicitudes_creado_en (creado_en), INDEX idx_solicitudes_responsable (responsable_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE solicitud_eventos (id INT AUTO_INCREMENT NOT NULL, solicitud_id INT NOT NULL, usuario_id INT DEFAULT NULL, tipo VARCHAR(20) NOT NULL, detalle LONGTEXT NOT NULL, creado_en DATETIME NOT NULL, INDEX idx_solicitud_eventos_solicitud (solicitud_id), INDEX idx_solicitud_eventos_usuario (usuario_id), INDEX idx_solicitud_eventos_creado_en (creado_en), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE solicitudes ADD CONSTRAINT FK_SOLICITUDES_RESPONSABLE FOREIGN KEY (responsable_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE solicitud_eventos ADD CONSTRAINT FK_SOLICITUD_EVENTOS_SOLICITUD FOREIGN KEY (solicitud_id) REFERENCES solicitudes (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE solicitud_eventos ADD CONSTRAINT FK_SOLICITUD_EVENTOS_USUARIO FOREIGN KEY (usuario_id) REFERENCES `user` (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE solicitudes DROP FOREIGN KEY FK_SOLICITUDES_RESPONSABLE');
        $this->addSql('ALTER TABLE solicitud_eventos DROP FOREIGN KEY FK_SOLICITUD_EVENTOS_SOLICITUD');
        $this->addSql('ALTER TABLE solicitud_eventos DROP FOREIGN KEY FK_SOLICITUD_EVENTOS_USUARIO');
        $this->addSql('DROP TABLE solicitud_eventos');
        $this->addSql('DROP TABLE solicitudes');
    }
}
