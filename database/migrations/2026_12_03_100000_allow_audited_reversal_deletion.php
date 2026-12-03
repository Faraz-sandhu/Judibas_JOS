<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') return;
        foreach (['accounting_guard_lines','accounting_guard_journal'] as $name) {
            $sql=DB::selectOne("SELECT pg_get_functiondef(?::regprocedure) AS definition",[$name.'()'])->definition;
            $guard=$name==='accounting_guard_lines'
                ? "IF TG_OP = 'DELETE' AND OLD.journal_id::text = current_setting('judibas.delete_reversal_id', true) THEN RETURN OLD; END IF;"
                : "IF TG_OP = 'DELETE' AND OLD.id::text = current_setting('judibas.delete_reversal_id', true) AND OLD.reversal_of IS NOT NULL THEN RETURN OLD; END IF; IF TG_OP = 'UPDATE' AND OLD.id::text = current_setting('judibas.restore_original_id', true) AND OLD.status='reversed' AND NEW.status='posted' AND NOT EXISTS(SELECT 1 FROM accounting_journals WHERE reversal_of=OLD.id) AND (to_jsonb(NEW)-'status'-'version'-'updated_at') = (to_jsonb(OLD)-'status'-'version'-'updated_at') THEN RETURN NEW; END IF;";
            DB::unprepared(preg_replace('/BEGIN/', 'BEGIN /* audited_selected_deletion */ '.$guard, $sql, 1));
        }
    }
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') return;
        foreach (['accounting_guard_lines','accounting_guard_journal'] as $name) {
            // Restore the original guards from the ledger migration, without changing data.
            $source=file_get_contents(database_path('migrations/2026_10_21_140000_create_accounting_ledger.php'));
            preg_match('/CREATE FUNCTION '.preg_quote($name,'/').'\(\).*?END \$\$;/s',$source,$match);
            if (!empty($match[0])) DB::unprepared(str_replace('CREATE FUNCTION','CREATE OR REPLACE FUNCTION',$match[0]));
        }
    }
};
