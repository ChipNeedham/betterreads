<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Goodreads\GoodreadsException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('goodreads:check-sessions')]
#[Description('Check every connected Goodreads session and flag the ones Goodreads no longer accepts')]
class CheckGoodreadsSessions extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $users = User::whereNotNull('goodreads_cookies')->get();
        $expired = 0;

        foreach ($users as $user) {
            try {
                $expired += $user->checkGoodreadsSession() ? 0 : 1;
            } catch (GoodreadsException $e) {
                $this->warn("User {$user->id}: {$e->getMessage()}");
            }

            usleep(app()->runningUnitTests() ? 0 : 1_000_000);
        }

        $this->info("Checked {$users->count()} sessions, {$expired} expired.");

        return self::SUCCESS;
    }
}
