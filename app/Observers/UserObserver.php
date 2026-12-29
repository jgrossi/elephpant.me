<?php

namespace App\Observers;

use App\Jobs\SyncCollectorSearchDocument;
use App\User;

class UserObserver
{
    public function creating(User $user): void
    {
        if (blank($user->username)) {
            $user->username = User::generateUsername($user);
        }
    }

    public function saved(User $user): void
    {
        if ($user->wasRecentlyCreated || $user->wasChanged(['name', 'username', 'country_code', 'is_public'])) {
            $this->syncSearchDocument($user);
        }
    }

    public function deleted(User $user): void
    {
        $this->syncSearchDocument($user);
    }

    private function syncSearchDocument(User $user): void
    {
        if (config('batteryincluded.driver') === 'batteryincluded') {
            SyncCollectorSearchDocument::dispatch($user->id);
        }
    }
}
