<?php

namespace Tests\Feature;

use App\Services\NewsWriter;
use App\Services\OpenAiNewsWriter;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class OpenAiNewsWriterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.openai.key' => 'test-key',
            'services.openai.url' => 'https://openai.test/v1',
            'services.openai.model' => 'test-model',
            'services.openai.reasoning_effort' => 'low',
        ]);
    }

    private function answer(array $json, string $finish = 'stop', string $refusal = null): array
    {
        return ['choices' => [[
            'finish_reason' => $finish,
            'message' => ['role' => 'assistant', 'content' => json_encode($json), 'refusal' => $refusal],
        ]]];
    }

    public function test_it_is_the_bound_writer_and_follows_the_key(): void
    {
        $writer = $this->app->make(NewsWriter::class);
        $this->assertInstanceOf(OpenAiNewsWriter::class, $writer);
        $this->assertTrue($writer->enabled());
        $this->assertSame('test-model', $writer->model());

        config(['services.openai.key' => '']);
        $this->assertFalse($writer->enabled());
    }

    public function test_summary_request_uses_a_strict_json_schema(): void
    {
        Http::fake(['openai.test/*' => Http::response($this->answer(['summary' => '  Rates rise.  ']))]);

        $summary = app(OpenAiNewsWriter::class)->summarizeStory([
            ['source' => 'bbc', 'title' => 'Rates rise', 'description' => 'The bank raised rates.'],
            ['source' => 'npr', 'title' => 'Bank lifts rates', 'description' => null],
        ]);

        $this->assertSame('Rates rise.', $summary);
        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->url() === 'https://openai.test/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && $body['model'] === 'test-model'
                && $body['reasoning_effort'] === 'low'
                && $body['max_completion_tokens'] === 2000
                && $body['messages'][0]['role'] === 'system'
                && str_contains($body['messages'][1]['content'], '[2] npr: Bank lifts rates')
                && $body['response_format']['type'] === 'json_schema'
                && $body['response_format']['json_schema']['strict'] === true
                && $body['response_format']['json_schema']['schema']['required'] === ['summary'];
        });
    }

    public function test_reasoning_effort_is_left_out_when_not_configured(): void
    {
        config(['services.openai.reasoning_effort' => '']);
        Http::fake(['openai.test/*' => Http::response($this->answer(['summary' => 'S']))]);

        app(OpenAiNewsWriter::class)->summarizeStory([['source' => 'bbc', 'title' => 'T', 'description' => 'D']]);

        Http::assertSent(fn (Request $request) => ! array_key_exists('reasoning_effort', $request->data()));
    }

    public function test_briefing_returns_title_and_items(): void
    {
        Http::fake(['openai.test/*' => Http::response($this->answer([
            'title' => ' Morning news ',
            'items' => [['story_id' => 7, 'text' => 'Rates rise.']],
        ]))]);

        $briefing = app(OpenAiNewsWriter::class)->briefing(
            [['story_id' => 7, 'sources' => 3, 'title' => 'Rates rise', 'description' => 'D']],
            'morning',
        );

        $this->assertSame(['title' => 'Morning news', 'items' => [['story_id' => 7, 'text' => 'Rates rise.']]], $briefing);
        Http::assertSent(fn (Request $request) => $request->data()['max_completion_tokens'] === 4000
            && str_contains($request->data()['messages'][1]['content'], 'story_id 7 (3 outlets): Rates rise'));
    }

    public function test_refusals_and_cut_off_answers_throw(): void
    {
        Http::fakeSequence('openai.test/*')
            ->push($this->answer([], refusal: 'I cannot help with that.'))
            ->push($this->answer(['summary' => 'Half'], finish: 'length'));
        $writer = app(OpenAiNewsWriter::class);
        $coverage = [['source' => 'bbc', 'title' => 'T', 'description' => 'D']];

        try {
            $writer->summarizeStory($coverage);
            $this->fail('Expected a refusal error');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('refused', $e->getMessage());
        }

        $this->expectExceptionMessage('stopped with length');
        $writer->summarizeStory($coverage);
    }

    public function test_client_errors_are_not_retried(): void
    {
        Http::fake(['openai.test/*' => Http::response(['error' => ['message' => 'bad key']], 401)]);

        try {
            app(OpenAiNewsWriter::class)->summarizeStory([['source' => 'bbc', 'title' => 'T', 'description' => 'D']]);
            $this->fail('Expected a request error');
        } catch (RequestException $e) {
            $this->assertSame(401, $e->response->status());
        }
        Http::assertSentCount(1);
    }
}
