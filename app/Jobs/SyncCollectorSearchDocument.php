<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Elephpant;
use App\Search\CollectorDocument;
use App\User;
use BatteryIncludedSdk\Exception\BatteryIncludedException;
use BatteryIncludedSdk\Service\SyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Keeps one collector of the BatteryIncluded collection in line with the user: stored while the herd is public,
 * removed once it is private or the account is gone.
 *
 * On a queue a failure is retried with growing pauses and ends in the failed jobs. Run inline, in the request that
 * changed the user, it is only logged: that request must not break, and the next full sync repairs the collector.
 */
class SyncCollectorSearchDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public int $userId)
    {
    }

    /**
     * Seconds to wait before each retry.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(SyncService $syncService): void
    {
        $user = User::query()->public()->with('elephpants:id')->find($this->userId);

        try {
            $response = $user instanceof User
                ? $syncService->syncOneOrManyElements(CollectorDocument::fromUser($user, Elephpant::query()->pluck('id')->all()))
                : $syncService->deleteElementsByIds(CollectorDocument::idFor($this->userId));
        } catch (BatteryIncludedException $batteryIncludedException) {
            $this->failOrLog($batteryIncludedException->getMessage(), $batteryIncludedException);

            return;
        }

        if (!$response->isSuccessful()) {
            $this->failOrLog(sprintf('HTTP %d: %s', $response->getStatusCode(), $response->getErrorMessage()));
        }
    }

    private function failOrLog(string $error, ?\Throwable $previous = null): void
    {
        if ($this->job !== null && $this->job->getConnectionName() !== 'sync') {
            throw new \RuntimeException(sprintf('BatteryIncluded sync of collector %d failed: %s', $this->userId, $error), 0, $previous);
        }

        Log::warning('BatteryIncluded collector sync failed.', ['user' => $this->userId, 'error' => $error]);
    }
}
