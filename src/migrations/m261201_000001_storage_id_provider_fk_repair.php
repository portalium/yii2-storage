<?php

use portalium\db\Migration;
use portalium\storage\Module;

class m261201_000001_storage_id_provider_fk_repair extends Migration
{
    public function init()
    {
        $this->db = 'db';
        parent::init();
    }

    public function safeUp()
    {
        $storageTable = '{{%' . Module::$tablePrefix . 'storage}}';
        $providerTable = '{{%' . Module::$tablePrefix . 'provider}}';

        $storageSchema = $this->db->getTableSchema($storageTable, true);
        if (
            $storageSchema === null
            || $storageSchema->getColumn('id_provider') === null
            || $this->db->getTableSchema($providerTable, true) === null
        ) {
            return;
        }

        $providerName = $this->db->schema->getRawTableName($providerTable);
        $hasTarget = false;

        foreach ($storageSchema->foreignKeys as $name => $foreignKey) {
            if (!array_key_exists('id_provider', $foreignKey)) {
                continue;
            }
            if ($foreignKey[0] === $providerName) {
                $hasTarget = true;
                continue;
            }
            $this->dropForeignKey($name, $storageTable);
        }

        if ($hasTarget) {
            return;
        }

        $this->execute(
            "UPDATE {$storageTable} SET id_provider = NULL WHERE id_provider IS NOT NULL"
            . " AND id_provider NOT IN (SELECT id_provider FROM {$providerTable})"
        );
        $this->addForeignKey(
            'fk_storage_storage_provider',
            $storageTable,
            'id_provider',
            $providerTable,
            'id_provider',
            'SET NULL',
            'CASCADE'
        );
    }

    public function safeDown()
    {
        return true;
    }
}
