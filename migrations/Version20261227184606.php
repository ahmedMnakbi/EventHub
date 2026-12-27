<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Reservations: a ticket type that has been reserved can no longer be deleted (foreign key).
 */
final class Version20261227184606 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Réservations et leurs lignes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE reservation (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, total NUMERIC(10, 2) NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, INDEX idx_reservation_status (status), UNIQUE INDEX uniq_reservation_reference (reference), INDEX IDX_42C84955A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reservation_item (id INT AUTO_INCREMENT NOT NULL, quantity INT NOT NULL, unit_price NUMERIC(10, 2) NOT NULL, reservation_id INT NOT NULL, ticket_type_id INT NOT NULL, UNIQUE INDEX uniq_reservation_item_ticket_type (reservation_id, ticket_type_id), INDEX IDX_922E876B83297E7 (reservation_id), INDEX IDX_922E876C980D5C1 (ticket_type_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE reservation_item ADD CONSTRAINT FK_922E876B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE reservation_item ADD CONSTRAINT FK_922E876C980D5C1 FOREIGN KEY (ticket_type_id) REFERENCES ticket_type (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955A76ED395');
        $this->addSql('ALTER TABLE reservation_item DROP FOREIGN KEY FK_922E876B83297E7');
        $this->addSql('ALTER TABLE reservation_item DROP FOREIGN KEY FK_922E876C980D5C1');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE reservation_item');
    }
}
