<?php

namespace App\Console\Commands;

use App\Services\Moderation\ChatFilterSummaries;
use Illuminate\Console\Command;

class SendChatFilterSummaries extends Command
{
    protected $signature = 'chat-filter:send-summaries
        {--minutes= : Send for matches without chat for this long (default: moderation.summary_delay_minutes)}
        {--hours=24 : Only look at blocked messages of the last hours}';

    protected $description = 'Sends the post-match chat filter inbox summaries of matches whose end was not reported';

    public function handle(ChatFilterSummaries $summaries): int
    {
        $minutes = (int) ($this->option('minutes') ?? config('moderation.summary_delay_minutes', 60));
        $sent = $summaries->sendPending(max(1, $minutes), max(1, (int) $this->option('hours')));

        $this->info("Sent {$sent} chat filter summaries.");

        return self::SUCCESS;
    }
}
