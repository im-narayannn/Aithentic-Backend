<?php

declare(strict_types=1);

namespace App\Utils;

/**
 * A utility class to process sort payloads and generate sort clauses for database queries.
 */
class SortHandler
{
    /**
     * Processes a sort payload and generates a single sort clause with a fully qualified column name.
     *
     * This method takes a sort payload, validates it against a list of allowed columns, and returns a sort clause
     * consisting of a column name and sort direction. If the payload is invalid or empty, it falls back to the
     * provided default column and direction.
     *
     * @param array|null $sortPayload The sort payload, where keys are field names and values are sort directions
     *                               (e.g., ['client_id' => 'asc', 'clientName' => 'desc']).
     * @param array $allowedColumns The list of valid database columns, including fully qualified names or aliases
     *                              (e.g., ['SipAadClients.client_id', 'SipAadClients.name as clientName']).
     * @param string $defaultColumn The default fully qualified column to sort by (e.g., 'SipAadClients.client_id').
     * @param string $defaultDirection The default sort direction ('asc' or 'desc'). Defaults to 'asc'.
     * @return array Returns an associative array with 'Column' (string) and 'Value' (string, 'asc' or 'desc') keys.
     */
    public static function getSortClause(
        ?array $sortPayload,
        array $allowedColumns,
        string $defaultColumn,
        string $defaultDirection = 'asc'
    ): array {
        // Initialize default sort clause
        $sortClause = [
            'Column' => $defaultColumn,
            'Value' => in_array(strtolower($defaultDirection), ['asc', 'desc']) ? strtolower($defaultDirection) : 'asc',
        ];

        // Return default if payload is invalid or empty
        if (!is_array($sortPayload) || empty($sortPayload)) {
            return $sortClause;
        }

        // Create mapping of field names to database columns
        $columnMapping = self::buildColumnMapping($allowedColumns);

        // Process the first valid sort field in the payload
        foreach ($sortPayload as $field => $direction) {
            // Skip if direction is null
            if ($direction === null) {
                continue;
            }

            $direction = strtolower($direction);
            // Validate direction and ensure the field is allowed
            if (!in_array($direction, ['asc', 'desc']) || !isset($columnMapping[$field])) {
                continue;
            }

            $sortClause['Column'] = $columnMapping[$field];
            $sortClause['Value'] = $direction;
            break; // Only process the first valid sort field
        }

        return $sortClause;
    }

    /**
     * Builds a mapping of field names to their corresponding database column names.
     *
     * This method processes the list of allowed columns, handling both aliased (e.g., 'SipAadClients.name as clientName')
     * and non-aliased (e.g., 'SipAadClients.client_id') columns, to create a mapping for use in sort clause generation.
     *
     * @param array $allowedColumns The list of valid database columns, including fully qualified names or aliases.
     * @return array An associative array mapping field names to their fully qualified column names.
     */
    private static function buildColumnMapping(array $allowedColumns): array
    {
        // FIXME: Building a mapping so dynamically can lead to issues if the allowed columns change.
        // It is recommended to define the mapping explicitly or ensure that the allowed columns are well-defined.
        $mapping = [];
        foreach ($allowedColumns as $column) {
            // Handle aliased columns (e.g., 'SipAadClients.name as clientName')
            if (preg_match('/^(.+)\s+as\s+(\w+)$/i', $column, $matches)) {
                $mapping[$matches[2]] = $matches[1]; // Map alias to column
            } else {
                // Handle non-aliased columns (e.g., 'SipAadClients.client_id')
                $fieldName = explode('.', $column)[1] ?? $column;
                $mapping[$fieldName] = $column; // Map field to full column
            }
        }
        return $mapping;
    }

    public static function getMultiSortClauses(
        ?array $sortPayload,
        array $allowedColumns,
        string $defaultColumn,
        string $defaultDirection = 'asc'
    ): array {
        // Fallback to default sort
        $defaultSort = [[
            'Column' => $defaultColumn,
            'Value' => in_array(strtolower($defaultDirection), ['asc', 'desc']) ? strtolower($defaultDirection) : 'asc',
        ]];
    
        if (!is_array($sortPayload) || empty($sortPayload)) {
            return $defaultSort;
        }
    
        // Build alias mapping from allowed columns
        $columnMapping = self::buildColumnMapping($allowedColumns);
        $sortClauses = [];
    
        foreach ($sortPayload as $item) {
            if (!isset($item['colId'], $item['sort'])) {
                continue;
            }
    
            $field = $item['colId'];
            $direction = strtolower($item['sort']);
    
            if (!in_array($direction, ['asc', 'desc']) || !isset($columnMapping[$field])) {
                continue;
            }
    
            $sortClauses[] = [
                'Column' => $columnMapping[$field],
                'Value' => $direction,
            ];
        }
    
        // If nothing valid was parsed, use the default
        return !empty($sortClauses) ? $sortClauses : $defaultSort;
    }
    
}
