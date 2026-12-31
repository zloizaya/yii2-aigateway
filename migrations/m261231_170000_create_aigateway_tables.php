<?php

declare(strict_types=1);

use yii\db\Migration;

/**
 * Таблицы модуля ИИ-шлюза: системные промпты, журнал запросов,
 * кэш каталога моделей, настройки и несекретные overrides провайдеров.
 */
class m261231_170000_create_aigateway_tables extends Migration
{
    public function safeUp(): void
    {
        if ($this->db->getTableSchema('{{%ai_system_prompt}}', true) === null) {
            $this->createTable('{{%ai_system_prompt}}', [
                'id' => $this->primaryKey(),
                'name' => $this->string(255)->notNull(),
                'content' => $this->text()->notNull(),
                'is_active' => $this->tinyInteger(1)->notNull()->defaultValue(1),
                'is_default' => $this->tinyInteger(1)->notNull()->defaultValue(0),
                'created_at' => $this->integer()->null(),
                'updated_at' => $this->integer()->null(),
            ]);
            $this->createIndex('idx_ai_system_prompt_active', '{{%ai_system_prompt}}', ['is_active', 'is_default']);
        }

        if ($this->db->getTableSchema('{{%ai_request_log}}', true) === null) {
            $this->createTable('{{%ai_request_log}}', [
                'id' => $this->primaryKey(),
                'provider' => $this->string(64)->notNull(),
                'model' => $this->string(255)->notNull(),
                'system_prompt_id' => $this->integer()->null(),
                'prompt_tokens' => $this->integer()->notNull()->defaultValue(0),
                'completion_tokens' => $this->integer()->notNull()->defaultValue(0),
                'total_tokens' => $this->integer()->notNull()->defaultValue(0),
                'cost_rub' => $this->decimal(12, 4)->notNull()->defaultValue(0),
                'finish_reason' => $this->string(64)->null(),
                'status' => $this->string(32)->notNull()->defaultValue('success'),
                'error_code' => $this->string(64)->null(),
                'duration_ms' => $this->integer()->notNull()->defaultValue(0),
                'created_at' => $this->integer()->null(),
                'user_id' => $this->integer()->null(),
            ]);
            $this->createIndex('idx_ai_request_log_provider', '{{%ai_request_log}}', 'provider');
            $this->createIndex('idx_ai_request_log_model', '{{%ai_request_log}}', 'model');
            $this->createIndex('idx_ai_request_log_status', '{{%ai_request_log}}', 'status');
            $this->createIndex('idx_ai_request_log_created', '{{%ai_request_log}}', 'created_at');
        }

        if ($this->db->getTableSchema('{{%ai_model_cache}}', true) === null) {
            $this->createTable('{{%ai_model_cache}}', [
                'id' => $this->primaryKey(),
                'provider' => $this->string(64)->notNull(),
                'model_id' => $this->string(255)->notNull(),
                'name' => $this->string(255)->null(),
                'pricing_json' => $this->text()->null(),
                'context_length' => $this->integer()->null(),
                'updated_at' => $this->integer()->null(),
            ]);
            $this->createIndex('uidx_ai_model_cache_provider_model', '{{%ai_model_cache}}', ['provider', 'model_id'], true);
            $this->createIndex('idx_ai_model_cache_provider', '{{%ai_model_cache}}', 'provider');
        }

        if ($this->db->getTableSchema('{{%ai_setting}}', true) === null) {
            $this->createTable('{{%ai_setting}}', [
                'id' => $this->primaryKey(),
                'name' => $this->string(64)->notNull(),
                'value' => $this->text()->null(),
                'updated_at' => $this->integer()->null(),
            ]);
            $this->createIndex('uidx_ai_setting_name', '{{%ai_setting}}', 'name', true);
        }

        if ($this->db->getTableSchema('{{%ai_provider_config}}', true) === null) {
            $this->createTable('{{%ai_provider_config}}', [
                'id' => $this->primaryKey(),
                'provider' => $this->string(64)->notNull(),
                'base_url' => $this->string(500)->null(),
                'enabled' => $this->tinyInteger(1)->notNull()->defaultValue(1),
                'supports_embeddings' => $this->tinyInteger(1)->notNull()->defaultValue(1),
                'extra_json' => $this->text()->null(),
                'updated_at' => $this->integer()->null(),
            ]);
            $this->createIndex('uidx_ai_provider_config_provider', '{{%ai_provider_config}}', 'provider', true);
        }
    }

    public function safeDown(): void
    {
        foreach ([
            '{{%ai_provider_config}}',
            '{{%ai_setting}}',
            '{{%ai_model_cache}}',
            '{{%ai_request_log}}',
            '{{%ai_system_prompt}}',
        ] as $table) {
            if ($this->db->getTableSchema($table, true) !== null) {
                $this->dropTable($table);
            }
        }
    }
}
