<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Schema;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use OxidNova\KernelContracts\Migration;

/**
 * The first tables of the kernel: API clients, access tokens, the plugin registry, idempotency keys and
 * the audit log. JSON documents are text columns: the kernel returns them as it received them.
 */
final class Version20261216100001 extends Migration
{
    public function getDescription(): string
    {
        return 'Clients, tokens, plugin registry, idempotency keys, audit log';
    }

    public function up(Schema $schema): void
    {
        $clients = $schema->createTable('kernel_clients');
        $clients->addColumn('id', 'string', ['length' => 64]);
        $clients->addColumn('certificate_fingerprint', 'string', ['length' => 64]);
        $clients->addColumn('scopes', 'text');
        $clients->addColumn('created_at', 'datetime_immutable');
        $clients->setPrimaryKey(['id']);
        $clients->addUniqueIndex(['certificate_fingerprint'], 'kernel_clients_fingerprint');

        $this->tokens($schema->createTable('kernel_tokens'));
        $this->plugins($schema->createTable('kernel_plugins'));
        $this->idempotencyKeys($schema->createTable('kernel_idempotency_keys'));
        $this->auditLog($schema->createTable('kernel_audit_log'));
    }

    private function tokens(Table $tokens): void
    {
        $tokens->addColumn('id', 'string', ['length' => 32]);
        $tokens->addColumn('token_hash', 'string', ['length' => 64]);
        $tokens->addColumn('client_id', 'string', ['length' => 64]);
        $tokens->addColumn('scopes', 'text');
        $tokens->addColumn('expires_at', 'datetime_immutable');
        $tokens->addColumn('created_at', 'datetime_immutable');
        $tokens->setPrimaryKey(['id']);
        $tokens->addUniqueIndex(['token_hash'], 'kernel_tokens_hash');
        $tokens->addForeignKeyConstraint('kernel_clients', ['client_id'], ['id'], [], 'kernel_tokens_client');
    }

    private function plugins(Table $plugins): void
    {
        $plugins->addColumn('id', 'string', ['length' => 32]);
        $plugins->addColumn('client_id', 'string', ['length' => 64]);
        $plugins->addColumn('name', 'string', ['length' => 190]);
        $plugins->addColumn('version', 'string', ['length' => 64]);
        $plugins->addColumn('state', 'string', ['length' => 16]);
        $plugins->addColumn('base_url', 'text');
        $plugins->addColumn('manifest', 'text');
        $plugins->addColumn('created_at', 'datetime_immutable');
        $plugins->setPrimaryKey(['id']);
        $plugins->addUniqueIndex(['name'], 'kernel_plugins_name');
        $plugins->addForeignKeyConstraint('kernel_clients', ['client_id'], ['id'], [], 'kernel_plugins_client');
    }

    private function idempotencyKeys(Table $keys): void
    {
        $keys->addColumn('client_id', 'string', ['length' => 64]);
        $keys->addColumn('operation', 'string', ['length' => 64]);
        $keys->addColumn('idempotency_key', 'string', ['length' => 128]);
        $keys->addColumn('request_hash', 'string', ['length' => 64]);
        $keys->addColumn('status', 'integer');
        $keys->addColumn('body', 'text');
        $keys->addColumn('created_at', 'datetime_immutable');
        $keys->setPrimaryKey(['client_id', 'operation', 'idempotency_key']);
    }

    /**
     * No foreign key: an entry stays when its client or its token is removed.
     */
    private function auditLog(Table $log): void
    {
        $log->addColumn('id', 'bigint', ['autoincrement' => true]);
        $log->addColumn('request_id', 'string', ['length' => 32]);
        $log->addColumn('client_id', 'string', ['length' => 64, 'notnull' => false]);
        $log->addColumn('token_id', 'string', ['length' => 32, 'notnull' => false]);
        $log->addColumn('operation', 'string', ['length' => 64, 'notnull' => false]);
        $log->addColumn('status', 'integer');
        $log->addColumn('occurred_at', 'datetime_immutable');
        $log->setPrimaryKey(['id']);
        $log->addIndex(['client_id', 'occurred_at'], 'kernel_audit_log_client');
    }
}
