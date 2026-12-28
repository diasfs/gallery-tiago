<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add album.photo_sort (upload | recent)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE album ADD photo_sort VARCHAR(16) DEFAULT 'upload' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE album DROP photo_sort');
    }
}