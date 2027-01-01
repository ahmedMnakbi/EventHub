<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20270101193303 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE ticket (id INT AUTO_INCREMENT NOT NULL, position INT NOT NULL, serial VARCHAR(40) NOT NULL, reservation_item_id INT NOT NULL, UNIQUE INDEX UNIQ_97A0ADA3D374C9DC (serial), UNIQUE INDEX uniq_ticket_item_position (reservation_item_id, position), INDEX IDX_97A0ADA375FAE9DB (reservation_item_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ticket ADD CONSTRAINT FK_97A0ADA375FAE9DB FOREIGN KEY (reservation_item_id) REFERENCES reservation_item (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE ticket DROP FOREIGN KEY FK_97A0ADA375FAE9DB');
        $this->addSql('DROP TABLE ticket');
    }
}
