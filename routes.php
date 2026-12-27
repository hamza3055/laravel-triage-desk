<?php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

Route::get('/', fn () => response(file_get_contents(__DIR__.'/inbox.html'))
    ->header('X-Frame-Options', 'DENY')->header('Referrer-Policy', 'no-referrer'));
Route::get('/health', fn () => 'ok');

final class DeskAuth
{
    public function handle(Request $request, Closure $next)
    {
        $key = (string) getenv('DESK_TOKEN');
        abort_unless($key !== '' && hash_equals($key, (string) $request->bearerToken()), 401);
        $request->headers->set('Accept', 'application/json');
        return $next($request)->header('Cache-Control', 'no-store');
    }
}

Route::middleware(DeskAuth::class)->group(function () {
    Route::get('/tickets', function (Request $request) {
        $request->validate(['before' => 'sometimes|integer|min:1', 'state' => 'sometimes|in:queued,manual,review,done']);
        $rows = DB::table('tickets')
            ->when($request->state, fn ($q, $state) => $q->where('state', $state))
            ->when($request->before, fn ($q, $id) => $q->where('id', '<', $id))
            ->orderByDesc('id')->limit(21)->get();
        return response()->json([
            'mode' => getenv('TRIAGE_MODE'),
            'tickets' => $rows->take(20)->values(),
            'next' => $rows->count() > 20 ? $rows[19]->id : null,
        ]);
    });

    Route::post('/tickets', function (Request $request) {
        $data = $request->validate(['body' => 'required|string|max:1800']);
        abort_if(RateLimiter::tooManyAttempts('desk-submit', 30), 429);
        RateLimiter::hit('desk-submit', 60);
        $mode = getenv('TRIAGE_MODE');
        abort_unless(in_array($mode, ['demo', 'openai'], true), 503);
        $id = DB::table('tickets')->insertGetId(['body' => $data['body'], 'mode' => $mode]);
        try {
            Illuminate\Support\Facades\Bus::dispatch(new SuggestCategory($id));
        } catch (Throwable $e) {
            DB::table('tickets')->where('id', $id)->where('state', 'queued')->update(['state' => 'manual']);
        }
        return response()->json(['id' => $id], 202);
    });

    Route::patch('/tickets/{id}', function (Request $request, int $id) {
        $data = $request->validate(['category' => ['required', Rule::in(['billing','technical','account','other']), 'string']]);
        $changed = DB::table('tickets')->where('id', $id)->whereNull('decision')
            ->update(['decision' => $data['category'], 'state' => 'done', 'reviewed_at' => now()]);
        abort_unless($changed, 409, 'Ticket unavailable or already reviewed.');
        return response()->json(['id' => $id, 'decision' => $data['category']]);
    })->whereNumber('id');
});
