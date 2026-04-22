<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Services\EventTestRunService;
use Illuminate\Console\Command;

class BuildEventTestDataset extends Command
{
    protected $signature = 'event-tests:build-dataset
                            {--event=* : Limit generation to specific event IDs}
                            {--output=all-events-dataset.json : Output filename under storage/app/test-runs}';

    protected $description = 'Build a non-destructive aggregate diploma test dataset for configured events';

    public function __construct(private EventTestRunService $runner)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $eventIds = array_values(array_filter(array_map('intval', (array) $this->option('event'))));

        $query = Event::query()->orderBy('id');
        if ($eventIds !== []) {
            $query->whereIn('id', $eventIds);
        }

        $events = $query->get()->filter(fn (Event $event) => !empty($event->diploma_conditions))->values();

        if ($events->isEmpty()) {
            $path = $this->runner->writeAggregateDataset($this->runner->buildAggregateDatasetPayload([]), (string) $this->option('output'));
            $this->warn('No events with diploma criteria were found. Wrote an empty dataset payload.');
            $this->line($path);
            return 0;
        }

        try {
            $payload = $this->runner->buildAggregateDatasetPayload($events);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return 1;
        }

        $path = $this->runner->writeAggregateDataset($payload, (string) $this->option('output'));

        $this->info(sprintf(
            'Generated %d dataset cases across %d events.',
            $payload['case_count'] ?? 0,
            $payload['event_count'] ?? 0,
        ));
        $this->line($path);

        return 0;
    }
}
