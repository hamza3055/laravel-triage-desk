<?php
// Offline OpenAI contract checks. No token, database or network required.
require __DIR__.'/vendor/autoload.php';
require __DIR__.'/TicketCategory.php';

use Illuminate\Http\Client\Factory;
use App\Services\TicketCategory;

$http = new Factory();
$http->preventStrayRequests();
$message = fn ($category) => ['status' => 'completed', 'output' => [
    ['type' => 'message', 'content' => [
        ['type' => 'output_text', 'text' => json_encode(['category' => $category])],
    ]],
]];
$http->fake(['https://api.openai.com/v1/responses' => $http->sequence()
    ->push($message('technical'))
    ->push($message('unknown'))
    ->push(['status' => 'completed', 'output' => [
        ['type' => 'message', 'content' => [['type' => 'refusal']]],
    ]])
    ->push(['status' => 'incomplete'])
    ->push([], 429)]);
$ai = new TicketCategory($http);
if ($ai->classify('Export crashed', 'fake') !== 'technical') {
    throw new LogicException('Expected technical label');
}
foreach (['unknown category', 'refusal', 'truncation', 'rate limit'] as $case) {
    try {
        $ai->classify('Test ticket', 'fake');
        throw new LogicException("Expected exception for $case");
    } catch (RuntimeException $expected) {
        echo "Handled $case\n";
    }
}
