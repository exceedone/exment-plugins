<?php

namespace App\Plugins\ExmentKintone;

use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Services\Sync\SyncExportResult;

/**
 * The columns a site keeps encrypted (Exment 7.3.0 and later) are sent with their real values: a
 * masked one would overwrite what the service has. The person who tries or sends a record is told
 * which of them are in it.
 */
trait EncryptedSent
{
    /** @param array<string, mixed> $values what is sent */
    protected function tellEncrypted(CustomValue $record, array $values, SyncExportResult $result): SyncExportResult
    {
        $core = 'Exceedone\Exment\Services\Encryption\EncryptedColumns';
        if (!class_exists($core) || !in_array($result->kind, [SyncExportResult::CREATED, SyncExportResult::UPDATED], true)) {
            return $result;
        }
        $sent = [];
        array_walk_recursive($values, function ($value) use (&$sent) {
            $sent[] = is_scalar($value) ? strval($value) : '';
        });
        $names = [];
        foreach ($record->custom_table->custom_columns ?? [] as $column) {
            $value = array_get((array) $record->value, $column->column_name);
            if (!$core::isEncrypted($column) || !is_scalar($value) || strval($value) === '') {
                continue;
            }
            foreach ($sent as $text) {
                if (str_contains($text, strval($value))) {
                    $names[] = strval($column->column_view_name);
                    break;
                }
            }
        }
        if (count($names) > 0) {
            $result->notes[] = Lang::t('export_encrypted', ['names' => implode(', ', $names)]);
        }

        return $result;
    }
}
