<?php

namespace App\Modules\CBT\Console;

use App\Modules\CBT\Services\CbtQuestionExcel;
use Illuminate\Console\Command;

class CleanupQuestionUploads extends Command
{
    protected $signature = 'oakfield:cleanup-cbt-question-uploads';

    protected $description = 'Delete expired private CBT question Excel uploads';

    public function handle(CbtQuestionExcel $uploads): int
    {
        $this->info('Expired CBT question uploads deleted: '.$uploads->cleanupExpiredFiles().'.');

        return self::SUCCESS;
    }
}
