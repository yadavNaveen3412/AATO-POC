<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Get Audit Status for a Set of Tables
    |--------------------------------------------------------------------------
    | Returns the current audit_enabled flag for each requested table.
    |
    | GET /audit/status?tables[]=users&tables[]=user_roles
    */
    public function status(Request $request)
    {
        $tables = $request->query('tables', []);

        if (empty($tables)) {
            return response()->json([]);
        }

        $rows = DB::table('audit_controls')
            ->whereIn('table_name', $tables)
            ->select('table_name', 'audit_enabled')
            ->get()
            ->keyBy('table_name');

        // Build a map: table_name => audit_enabled (bool)
        $result = [];
        foreach ($tables as $table) {
            $result[$table] = isset($rows[$table])
                ? (bool) $rows[$table]->audit_enabled
                : false;
        }

        return response()->json($result);
    }


    /*
    |--------------------------------------------------------------------------
    | Toggle Audit Trail for One or More Tables
    |--------------------------------------------------------------------------
    | Sets audit_enabled on each provided table. For "users" scope this covers
    | both the `users` table and the `user_roles` pivot table.
    |
    | POST /audit/toggle
    | Body: { "tables": ["users", "user_roles"], "enabled": true }
    */
    public function toggle(Request $request)
    {
        $validated = $request->validate([
            'tables'   => ['required', 'array', 'min:1'],
            'tables.*' => ['required', 'string', 'max:100'],
            'enabled'  => ['required', 'boolean'],
        ]);

        $tables  = $validated['tables'];
        $enabled = $validated['enabled'];

        foreach ($tables as $table) {
            DB::table('audit_controls')
                ->where('table_name', $table)
                ->update(['audit_enabled' => $enabled, 'updated_at' => now()]);
        }

        // Return the new state for each table so the client can confirm
        $rows = DB::table('audit_controls')
            ->whereIn('table_name', $tables)
            ->select('table_name', 'audit_enabled')
            ->get()
            ->keyBy('table_name');

        $result = [];
        foreach ($tables as $table) {
            $result[$table] = isset($rows[$table])
                ? (bool) $rows[$table]->audit_enabled
                : false;
        }

        return response()->json([
            'message' => 'Audit trail updated successfully',
            'audit'   => $result,
        ]);
    }
}
