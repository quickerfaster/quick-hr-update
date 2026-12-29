<?php

namespace App\Http\Controllers;

use App\Models\DatabasePool;
use Illuminate\Http\Request;

/**
 * Database pool management for the platform (/system/database-pool).
 *
 * cPanel constraint: the MySQL user on cPanel hosting typically lacks the
 * CREATE DATABASE privilege, so this controller does NOT create physical
 * databases. Instead:
 *
 *   1. The page generates CREATE DATABASE SQL for the admin to run in
 *      phpMyAdmin (suggested next names: client_011, client_012, ...,
 *      optionally prefixed via TENANCY_DATABASE_PREFIX).
 *   2. The "Add to Pool" form registers databases the admin has ALREADY
 *      created in cPanel — it only inserts rows into database_pool.
 */
class DatabasePoolController
{
    /**
     * Show the database pool dashboard.
     */
    public function index()
    {
        $total = DatabasePool::count();
        $available = DatabasePool::availableCount();
        $assigned = DatabasePool::assignedCount();
        $failed = $total - $available - $assigned;

        $databases = DatabasePool::with('company')
            ->orderBy('database_name')
            ->get();

        $lowPool = $available < 5;

        // Suggested names for the SQL-generation helper (cPanel workaround)
        $suggestedNames = DatabasePool::suggestNextNames(5);

        return view('admin.database-pool', compact(
            'total',
            'available',
            'assigned',
            'failed',
            'databases',
            'lowPool',
            'suggestedNames',
        ));
    }

    /**
     * Register pre-created databases into the pool.
     *
     * Accepts one database name per line. Names are validated against
     * /^[a-zA-Z0-9_-]+$/ (cPanel account prefixes may contain hyphens, e.g.
     * widelyh_db-001) and must be <= 64 chars. Duplicates are skipped.
     * Physical databases must already exist (created by the admin in
     * cPanel/phpMyAdmin).
     */
    public function add(Request $request)
    {
        $request->validate([
            'database_names' => 'required|string|max:5000',
        ]);

        $names = array_values(array_filter(array_map(
            'trim',
            explode("\n", $request->database_names),
        )));

        if (empty($names)) {
            return redirect()->back()->with('error', 'Enter at least one database name.');
        }

        $added = 0;
        $skipped = [];

        foreach ($names as $name) {
            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $name) || strlen($name) > 64) {
                $skipped[] = $name . ' (invalid name)';
                continue;
            }

            if (DatabasePool::where('database_name', $name)->exists()) {
                $skipped[] = $name . ' (already in pool)';
                continue;
            }

            DatabasePool::create([
                'database_name' => $name,
                'status' => 'available',
            ]);

            $added++;
        }

        $message = "{$added} database(s) added to the pool.";
        if ($skipped) {
            $message .= ' Skipped: ' . implode(', ', $skipped) . '.';
        }

        return redirect()->back()->with($added > 0 ? 'success' : 'error', $message);
    }
}
