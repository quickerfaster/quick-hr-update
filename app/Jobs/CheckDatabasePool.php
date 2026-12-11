<?php

namespace App\Jobs;

use App\Models\DatabasePool;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CheckDatabasePool implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Alert threshold — send email when available databases drop below this.
     */
    protected int $alertThreshold = 5;

    public function handle(): void
    {
        $available = DatabasePool::availableCount();

        Log::info("Database pool check: {$available} available");

        if ($available <= $this->alertThreshold) {
            $adminEmail = config('mail.from.address', 'admin@widelyhr.com');

            Log::warning("Database pool low: {$available} remaining. Alert sent to {$adminEmail}.");

            // Send email alert
            try {
                Mail::raw(
                    "Database pool is low!\n\nAvailable databases: {$available}\nThreshold: {$this->alertThreshold}\n\nPlease add more databases to the pool via cPanel.\n\n— WidelyHR System",
                    function ($message) use ($adminEmail) {
                        $message->to($adminEmail)
                            ->subject("⚠️ Database Pool Low — {$this->availableCount()} remaining");
                    }
                );
            } catch (\Exception $e) {
                Log::error('Failed to send pool alert email', ['error' => $e->getMessage()]);
            }
        }
    }

    protected function availableCount(): int
    {
        return DatabasePool::availableCount();
    }
}
