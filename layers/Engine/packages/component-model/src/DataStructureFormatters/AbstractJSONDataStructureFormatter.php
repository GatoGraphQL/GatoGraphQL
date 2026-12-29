<?php

declare(strict_types=1);

namespace PoP\ComponentModel\DataStructureFormatters;

use PoP\ComponentModel\App;
use PoP\ComponentModel\Enums\DatabasesOutputModes;
use PoP\GraphQLParser\Spec\Parser\Ast\FieldInterface;
use SplObjectStorage;
use stdClass;

use function json_encode;

abstract class AbstractJSONDataStructureFormatter extends AbstractDataStructureFormatter
{
    public function getContentType(): string
    {
        return 'application/json';
    }

    /**
     * @param array<string,mixed> $data
     */
    public function getOutputContent(array &$data): string
    {
        return (string)json_encode($data);
    }

    /**
     * @return array<string,mixed>
     * @param array<string,mixed> $data
     */
    public function getFormattedData(array $data): array
    {
        /**
         * Convert entries from SplObjectStorage to string
         */
        if (isset($data['databases'])) {
            $data['databases'] = $this->getDatabasesOutput($data['databases']);
        }
        if (isset($data['unionTypeOutputKeyIDs'])) {
            $data['unionTypeOutputKeyIDs'] = $this->getDatabasesOutput($data['unionTypeOutputKeyIDs']);
        }
        return $data;
    }

    /**
     * @return array<string,mixed>
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>>|array<string,array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>>> $databases
     */
    protected function getDatabasesOutput(array $databases): array
    {
        $outputDatabase = [];
        /** @var DatabasesOutputModes */
        $dboutputmode = App::getState('dboutputmode');
        if ($dboutputmode === DatabasesOutputModes::SPLITBYDATABASES) {
            /**
             * Notifications can appear under "database" and
             * "userstatedatabase", showing different fields on each.
             */
            foreach ($databases as $databaseName => $database) {
                // @phpstan-ignore-next-line
                $this->addDatabaseOutput($database, $outputDatabase);
            }
        } elseif ($dboutputmode === DatabasesOutputModes::COMBINED) {
            // @phpstan-ignore-next-line
            $this->addDatabaseOutput($databases, $outputDatabase);
        }

        return $outputDatabase;
    }

    /**
     * The "databases" contains entries of type SplObjectStorage,
     * so these must be handled separately.
     *
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>> $database
     * @param array<string,array<string|int,stdClass>> $outputDatabase
     */
    protected function addDatabaseOutput(array &$database, array &$outputDatabase): void
    {
        foreach ($database as $dbKey => $dbObjectIDStorage) {
            foreach ($dbObjectIDStorage as $dbObjectID => $dbObjectStorage) {
                $outputDatabase[$dbKey][$dbObjectID] ??= new stdClass();
                /** @var FieldInterface $field */
                foreach ($dbObjectStorage as $field) {
                    /** @var mixed $field */
                    $fieldValue = $dbObjectStorage[$field];
                    $outputDatabase[$dbKey][$dbObjectID]->{$field->getOutputKey()} = $fieldValue;
                }
            }
        }
    }
}
