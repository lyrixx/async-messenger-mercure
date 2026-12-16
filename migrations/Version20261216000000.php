<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Update processed_messages for Messenger Monitor 0.8';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE processed_messages ADD message_id VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE processed_messages ADD correlation_id VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE processed_messages ADD causation_id VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE processed_messages ADD input JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE processed_messages ALTER description TYPE TEXT');
        $this->addSql('ALTER TABLE processed_messages ALTER memory_usage TYPE BIGINT');
        $this->addSql('CREATE INDEX IDX_4CC3B3B4537A1329 ON processed_messages (message_id)');
        $this->addSql('CREATE INDEX IDX_4CC3B3B49924E382 ON processed_messages (correlation_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_4CC3B3B4537A1329');
        $this->addSql('DROP INDEX IDX_4CC3B3B49924E382');
        $this->addSql('ALTER TABLE processed_messages ALTER memory_usage TYPE INT');
        $this->addSql('ALTER TABLE processed_messages ALTER description TYPE VARCHAR(255)');
        $this->addSql('ALTER TABLE processed_messages DROP input');
        $this->addSql('ALTER TABLE processed_messages DROP causation_id');
        $this->addSql('ALTER TABLE processed_messages DROP correlation_id');
        $this->addSql('ALTER TABLE processed_messages DROP message_id');
    }
}
