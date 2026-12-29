<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Elephpant;
use App\Search\CollectorDocument;
use App\Search\ElephpantDocument;
use App\User;
use BatteryIncludedSdk\Dto\AbstractDto;
use BatteryIncludedSdk\Exception\BatteryIncludedException;
use BatteryIncludedSdk\Service\SyncService;
use Illuminate\Console\Command;

class SyncElephpantSearch extends Command
{
    private const int BATCH_SIZE = 500;

    #[\Override]
    protected $signature = 'elephpants:sync-search';

    #[\Override]
    protected $description = 'Replace the BatteryIncluded collection with the current elePHPant catalogue and the collectors with a public herd';

    public function handle(SyncService $syncService): int
    {
        if (config('batteryincluded.collection') === '' || config('batteryincluded.api_key') === '') {
            $this->error('Set BATTERYINCLUDED_COLLECTION and BATTERYINCLUDED_API_KEY first.');

            return self::FAILURE;
        }

        $catalogue = Elephpant::query()->orderBy('id')->get();
        $catalogueIds = $catalogue->modelKeys();

        $elephpants = $catalogue
            ->map(fn (Elephpant $elephpant): AbstractDto => ElephpantDocument::fromElephpant($elephpant));

        if ($elephpants->isEmpty()) {
            $this->error('There are no elePHPants to sync, the collection was left untouched.');

            return self::FAILURE;
        }

        $collectors = User::query()
            ->public()
            ->select(['id', 'name', 'username', 'country_code'])
            ->with('elephpants:id')
            ->orderBy('id')
            ->get()
            ->map(fn (User $user): AbstractDto => CollectorDocument::fromUser($user, $catalogueIds));

        $batches = $elephpants->concat($collectors)->chunk(self::BATCH_SIZE)->values();
        $transactionId = 'full-sync-'.now()->format('YmdHis');
        $rejected = 0;

        foreach ($batches as $index => $batch) {
            try {
                $response = $syncService->syncFullBatchElements($transactionId, $index === $batches->count() - 1, ...$batch->values()->all());
            } catch (BatteryIncludedException $exception) {
                $this->error('Sync failed: '.$exception->getMessage());

                return self::FAILURE;
            }

            if (!$response->isSuccessful()) {
                $this->error(sprintf('Sync failed with status %d: %s', $response->getStatusCode(), $response->getErrorMessage()));

                return self::FAILURE;
            }

            foreach ($response->getBody() as $result) {
                if (is_array($result) && ($result['success'] ?? true) !== true) {
                    $rejected++;
                    $this->warn(sprintf('%s was rejected: %s', $result['id'] ?? 'A document', json_encode($result)));
                }
            }
        }

        if ($rejected > 0) {
            $this->error(sprintf('%d of %d documents were rejected.', $rejected, $elephpants->count() + $collectors->count()));

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Synced %d elePHPants and %d collectors to %s.',
            $elephpants->count(),
            $collectors->count(),
            config('batteryincluded.collection')
        ));

        return self::SUCCESS;
    }
}
