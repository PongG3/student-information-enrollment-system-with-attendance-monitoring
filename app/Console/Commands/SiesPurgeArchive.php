<?php

namespace App\Console\Commands;

use App\Services\ArchivePurge;
use Illuminate\Console\Command;

class SiesPurgeArchive extends Command
{
    protected $signature = 'sies:purge-archive';

    protected $description = 'Delete for good the records archived over ' . ArchivePurge::DAYS . ' days ago (students with enrollment or attendance history are kept)';

    public function handle(): int
    {
        $deleted = ArchivePurge::run();
        $this->info($deleted ? "Deleted {$deleted} archived record(s) older than " . ArchivePurge::DAYS . ' days.' : 'Nothing to delete.');

        return self::SUCCESS;
    }
}
