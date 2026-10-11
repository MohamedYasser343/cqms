<?php

return [
    'backup_directory' => env('CQMS_BACKUP_DIRECTORY') ?: storage_path('app/private/backups'),
    'backup_daily' => (int) env('CQMS_BACKUP_DAILY', 7),
    'backup_weekly' => (int) env('CQMS_BACKUP_WEEKLY', 4),
];
