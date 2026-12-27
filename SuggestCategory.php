<?php
use App\Services\AiMemo;
use App\Services\TicketCategory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class SuggestCategory implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $id) {}

    public function handle(TicketCategory $classifier): void
    {
        $pending = DB::table('tickets')->where('id', $this->id)->where('state', 'queued');
        $ticket = (clone $pending)->first();
        if (!$ticket) return;

        $model = getenv('OPENAI_MODEL') ?: 'gpt-4.1-mini';
        $memo = new AiMemo(Cache::store('redis'));
        $label = $memo->remember('desk', "v1:$ticket->mode:$model", $ticket->body,
            static fn () => match ($ticket->mode) {
                'demo' => self::demo($ticket->body),
                'openai' => $classifier->classify($ticket->body, (string) getenv('OPENAI_API_KEY'), $model),
            });
        // A reviewer can decide while the model is running. Their decision always wins.
        $pending->update(['suggestion' => $label, 'state' => 'review']);
    }

    public function failed(?Throwable $error): void
    {
        DB::table('tickets')->where('id', $this->id)->where('state', 'queued')
            ->update(['state' => 'manual']);
    }

    public static function demo(string $body): string
    {
        return match (true) {
            (bool) preg_match('/invoice|payment|refund|charged/i', $body) => 'billing',
            (bool) preg_match('/password|login|account|sign in/i', $body) => 'account',
            (bool) preg_match('/crash|error|timeout|broken/i', $body) => 'technical',
            default => 'other',
        };
    }
}
