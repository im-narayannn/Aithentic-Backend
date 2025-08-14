<?php

namespace App\Repository;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ValidationMessageRepository
{

    /**
     * Get aggregated validation results efficiently using raw SQL.
     * Eloquent cannot represent the required CTEs, nested JSON aggregation, and grouping in a single performant query.
     *
     * @param int $metaRequestId
     * @return array
     */
    public function getValidationResults(int $metaRequestId, int $techTypeId, int $techGroupId): array
    {
        $sql = <<<SQL
        WITH all_assets AS (
            SELECT MetaDataAssetTempId
            FROM MetaDataAssetTemp
            WHERE MetaRequestId = :metaRequestId
            AND TechTypeId = :techTypeId
            AND TechGroupId = :techGroupId
        ),
        joined_messages AS (
            SELECT
                mvml.MetaDataAssetTempId,
                avm.AssetValidationMessageId,
                avm.Message,
                avm.Severity
            FROM MetaDataValidationMessageLink mvml
            JOIN all_assets aa ON aa.MetaDataAssetTempId = mvml.MetaDataAssetTempId
            JOIN AssetValidationMessage avm ON avm.AssetValidationMessageId = mvml.AssetValidationMessageId
        ),
        distinct_messages AS (
            SELECT DISTINCT
                MetaDataAssetTempId,
                AssetValidationMessageId,
                Message,
                Severity
            FROM joined_messages
        ),
        errors AS (
            SELECT
                AssetValidationMessageId,
                Message,
                COUNT(*) AS cnt
            FROM distinct_messages
            WHERE Severity = 'ERROR'
            GROUP BY AssetValidationMessageId, Message
        ),
        warnings AS (
            SELECT
                AssetValidationMessageId,
                Message,
                COUNT(*) AS cnt
            FROM distinct_messages
            WHERE Severity = 'WARNING'
            GROUP BY AssetValidationMessageId, Message
        ),
        asset_flags AS (
            SELECT
                dm.MetaDataAssetTempId,
                MAX(CASE WHEN dm.Severity = 'ERROR' THEN 1 ELSE 0 END) AS has_error,
                MAX(CASE WHEN dm.Severity = 'WARNING' THEN 1 ELSE 0 END) AS has_warning
            FROM distinct_messages dm
            GROUP BY dm.MetaDataAssetTempId
        ),
        totals AS (
            SELECT
                (SELECT COUNT(*) FROM asset_flags WHERE has_error = 1) AS total_with_errors,
                (SELECT COUNT(*) FROM asset_flags WHERE has_error = 0 AND has_warning = 1) AS total_with_warnings,
                (SELECT COUNT(*) FROM all_assets WHERE MetaDataAssetTempId NOT IN (
                    SELECT MetaDataAssetTempId FROM asset_flags
                )) AS ready_to_import
        )
        SELECT
            t.total_with_errors,
            (
                SELECT JSON_ARRAYAGG(
                    JSON_OBJECT(
                        'id', e.AssetValidationMessageId,
                        'message', e.Message,
                        'count', e.cnt
                    )
                )
                FROM errors e
            ) AS error_messages,
            t.total_with_warnings,
            (
                SELECT JSON_ARRAYAGG(
                    JSON_OBJECT(
                        'id', w.AssetValidationMessageId,
                        'message', w.Message,
                        'count', w.cnt
                    )
                )
                FROM warnings w
            ) AS warning_messages,
            t.ready_to_import
        FROM totals t;
        SQL;

        $result = DB::selectOne($sql, [
            'metaRequestId' => $metaRequestId,
            'techTypeId' => $techTypeId,
            'techGroupId' => $techGroupId,
        ]);

        return [
            'errors' => [
                'total' => (int) ($result->total_with_errors ?? 0),
                'messages' => json_decode($result->error_messages ?? '[]', true),
            ],
            'warnings' => [
                'total' => (int) ($result->total_with_warnings ?? 0),
                'messages' => json_decode($result->warning_messages ?? '[]', true),
            ],
            'ready_to_import' => (int) ($result->ready_to_import ?? 0),
        ];
    }
}
