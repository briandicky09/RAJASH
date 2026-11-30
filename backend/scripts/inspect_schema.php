<?php

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$tables = [
    'users',
    'incomes',
    'expenses',
    'expense_categories',
    'receivables',
    'receivable_payments',
    'import_batches',
    'import_errors'
];

foreach ($tables as $table) {
    echo "========================================================================\n";
    echo "TABLE: {$table}\n";
    echo "========================================================================\n";
    
    $cols = DB::select("SHOW COLUMNS FROM {$table}");
    foreach ($cols as $c) {
        $keyDesc = '';
        if ($c->Key === 'PRI') $keyDesc = '🔑 [PRIMARY KEY]';
        elseif ($c->Key === 'UNI') $keyDesc = '⭐ [UNIQUE KEY]';
        elseif ($c->Key === 'MUL') $keyDesc = '🔗 [INDEX / FOREIGN KEY]';
        
        printf("  %-25s %-20s %-8s %s\n", $c->Field, $c->Type, $c->Null, $keyDesc);
    }
    
    // Check foreign keys
    $fks = DB::select("
        SELECT 
            COLUMN_NAME, 
            REFERENCED_TABLE_NAME, 
            REFERENCED_COLUMN_NAME 
        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
        WHERE TABLE_SCHEMA = DATABASE() 
          AND TABLE_NAME = '{$table}' 
          AND REFERENCED_TABLE_NAME IS NOT NULL
    ");
    
    if (!empty($fks)) {
        echo "  Relations (Foreign Keys):\n";
        foreach ($fks as $fk) {
            echo "    -> {$fk->COLUMN_NAME} REFERENCES {$fk->REFERENCED_TABLE_NAME}({$fk->REFERENCED_COLUMN_NAME})\n";
        }
    }
    echo "\n";
}
