<?php
namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-30 12:00:00 UTC');
        $this->user = User::create(['google_sub' => '1', 'email' => 'a@example.com', 'name' => 'A']);
        $this->user->connection()->create(['access_token' => 'tok', 'refresh_token' => 'ref', 'expires_at' => now()->addHour()]);
        $this->location = Location::create([
            'user_id' => $this->user->id,
            'account_name' => 'accounts/1',
            'account_title' => 'Acme',
            'name' => 'locations/1',
            'title' => 'Downtown Cafe',
        ]);
        $this->actingAs($this->user);
    }

    private function dailyResponse(): array
    {
        return [
            'multiDailyMetricTimeSeries' => [
                [
                    'dailyMetricTimeSeries' => [
                        [
                            'dailyMetric' => 'BUSINESS_IMPRESSIONS_DESKTOP_SEARCH',
                            'timeSeries' => [
                                'datedValues' => [
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 28], 'value' => '40'],
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 29]], // omitted zero
                                ],
                            ],
                        ],
                        [
                            'dailyMetric' => 'BUSINESS_IMPRESSIONS_MOBILE_SEARCH',
                            'timeSeries' => [
                                'datedValues' => [
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 28], 'value' => '60'],
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 29], 'value' => '25'],
                                ],
                            ],
                        ],
                        [
                            'dailyMetric' => 'BUSINESS_IMPRESSIONS_DESKTOP_MAPS',
                            'timeSeries' => [
                                'datedValues' => [
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 28], 'value' => '15'],
                                ],
                            ],
                        ],
                        [
                            'dailyMetric' => 'BUSINESS_IMPRESSIONS_MOBILE_MAPS',
                            'timeSeries' => [
                                'datedValues' => [
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 28], 'value' => '35'],
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 29], 'value' => '10'],
                                ],
                            ],
                        ],
                        [
                            'dailyMetric' => 'WEBSITE_CLICKS',
                            'timeSeries' => [
                                'datedValues' => [
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 28], 'value' => '12'],
                                ],
                            ],
                        ],
                        [
                            'dailyMetric' => 'CALL_CLICKS',
                            'timeSeries' => [
                                'datedValues' => [
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 28], 'value' => '5'],
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 29], 'value' => '3'],
                                ],
                            ],
                        ],
                        [
                            'dailyMetric' => 'BUSINESS_DIRECTION_REQUESTS',
                            'timeSeries' => [
                                'datedValues' => [
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 28], 'value' => '7'],
                                ],
                            ],
                        ],
                        [
                            'dailyMetric' => 'MESSAGING_CLICKS',
                            'timeSeries' => [
                                'datedValues' => [
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 29], 'value' => '2'],
                                ],
                            ],
                        ],
                        [
                            'dailyMetric' => 'BUSINESS_BOOKINGS',
                            'timeSeries' => [
                                'datedValues' => [
                                    ['date' => ['year' => 2026, 'month' => 12, 'day' => 28], 'value' => '4'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_daily_metrics_sends_repeated_daily_metrics_params_and_summarizes_totals(): void
    {
        Http::fake([
            'businessprofileperformance.googleapis.com/v1/locations/1:fetchMultiDailyMetricsTimeSeries*' => Http::response($this->dailyResponse()),
        ]);

        $res = $this->get("/locations/{$this->location->id}/performance?start=2026-12-28&end=2026-12-29")
            ->assertOk()
            ->assertSee('Performance: Downtown Cafe')
            ->assertSee('185') // total impressions: 40+60+25+15+35+10
            ->assertSee('33'); // total actions: 12+5+3+7+2+4

        $report = $res->viewData('report');
        $this->assertSame(185, $report['summary']['totalImpressions']);
        $this->assertSame(125, $report['summary']['searchImpressions']);
        $this->assertSame(60, $report['summary']['mapsImpressions']);
        $this->assertSame(55, $report['summary']['desktopImpressions']);
        $this->assertSame(130, $report['summary']['mobileImpressions']);
        $this->assertSame(33, $report['summary']['totalActions']);
        $this->assertSame('2026-12-29', $report['days'][0]['date']);
        $this->assertSame(35, $report['days'][0]['impressions']);
        $this->assertSame('2026-12-28', $report['days'][1]['date']);
        $this->assertSame(150, $report['days'][1]['impressions']);

        Http::assertSent(function (HttpRequest $req) {
            $url = $req->url();

            return str_starts_with($url, 'https://businessprofileperformance.googleapis.com/v1/locations/1:fetchMultiDailyMetricsTimeSeries?')
                && str_contains($url, 'dailyMetrics=BUSINESS_IMPRESSIONS_DESKTOP_SEARCH&dailyMetrics=BUSINESS_IMPRESSIONS_MOBILE_SEARCH')
                && str_contains($url, 'dailyMetrics=MESSAGING_CLICKS&dailyMetrics=BUSINESS_BOOKINGS')
                && ! str_contains($url, 'dailyMetrics[')
                && ! str_contains($url, 'dailyMetrics%5B')
                && str_contains($url, 'dailyRange.start_date.year=2026&dailyRange.start_date.month=12&dailyRange.start_date.day=28')
                && str_contains($url, 'dailyRange.end_date.year=2026&dailyRange.end_date.month=12&dailyRange.end_date.day=29');
        });
    }

    public function test_daily_metrics_caches_results_and_refresh_bypasses_cache(): void
    {
        Http::fake([
            'businessprofileperformance.googleapis.com/*' => Http::response($this->dailyResponse()),
        ]);

        $this->get("/locations/{$this->location->id}/performance?preset=7")->assertOk();
        $this->get("/locations/{$this->location->id}/performance?preset=7")->assertOk();
        Http::assertSentCount(1);

        $this->get("/locations/{$this->location->id}/performance?preset=7&refresh=1")->assertOk();
        Http::assertSentCount(2);
    }

    public function test_daily_metrics_rejects_invalid_and_too_old_date_ranges(): void
    {
        $this->get("/locations/{$this->location->id}/performance?start=2026-12-20&end=2026-12-10")
            ->assertRedirect("/locations/{$this->location->id}/performance")
            ->assertSessionHasErrors('end');

        $this->get("/locations/{$this->location->id}/performance?start=2024-01-01&end=2024-01-15")
            ->assertRedirect("/locations/{$this->location->id}/performance")
            ->assertSessionHasErrors('start');

        Http::assertNothingSent();
    }

    public function test_search_keywords_renders_exact_counts_privacy_thresholds_and_pagination(): void
    {
        Http::fake([
            'businessprofileperformance.googleapis.com/v1/locations/1/searchkeywords/impressions/monthly*pageToken=tok2*' => Http::response([
                'searchKeywordsCounts' => [
                    ['searchKeyword' => 'latte art', 'insightsValue' => ['threshold' => '15']],
                ],
            ]),
            'businessprofileperformance.googleapis.com/v1/locations/1/searchkeywords/impressions/monthly*' => Http::response([
                'searchKeywordsCounts' => [
                    ['searchKeyword' => 'coffee shop near me', 'insightsValue' => ['value' => '342']],
                    ['searchKeyword' => 'espresso bar', 'insightsValue' => ['threshold' => '15']],
                ],
                'nextPageToken' => 'tok2',
            ]),
        ]);

        $this->get("/locations/{$this->location->id}/keywords?start_month=2026-09&end_month=2026-11")
            ->assertOk()
            ->assertSee('coffee shop near me')
            ->assertSee('342')
            ->assertSee('espresso bar')
            ->assertSee('< 15')
            ->assertSee('Next page')
            ->assertSee('page=tok2');

        $this->get("/locations/{$this->location->id}/keywords?start_month=2026-09&end_month=2026-11&page=tok2")
            ->assertOk()
            ->assertSee('latte art')
            ->assertSee('First page');

        Http::assertSent(fn (HttpRequest $req) => str_contains($req->url(), 'monthlyRange.start_month.year=2026')
            && str_contains($req->url(), 'monthlyRange.start_month.month=9')
            && str_contains($req->url(), 'monthlyRange.end_month.year=2026')
            && str_contains($req->url(), 'monthlyRange.end_month.month=11')
            && str_contains($req->url(), 'pageSize=100'));
    }

    public function test_search_keywords_filters_case_insensitively_across_multiple_pages(): void
    {
        Http::fake([
            'businessprofileperformance.googleapis.com/v1/locations/1/searchkeywords/impressions/monthly*pageToken=p2*' => Http::response([
                'searchKeywordsCounts' => [
                    ['searchKeyword' => 'Iced espresso', 'insightsValue' => ['value' => '80']],
                    ['searchKeyword' => 'matcha tea', 'insightsValue' => ['threshold' => '15']],
                ],
            ]),
            'businessprofileperformance.googleapis.com/v1/locations/1/searchkeywords/impressions/monthly*' => Http::response([
                'searchKeywordsCounts' => [
                    ['searchKeyword' => 'Espresso Bar', 'insightsValue' => ['value' => '210']],
                    ['searchKeyword' => 'bakery downtown', 'insightsValue' => ['value' => '120']],
                ],
                'nextPageToken' => 'p2',
            ]),
        ]);

        $this->get("/locations/{$this->location->id}/keywords?start_month=2026-09&end_month=2026-11&q=ESPRESSO")
            ->assertOk()
            ->assertSee('Espresso Bar')
            ->assertSee('Iced espresso')
            ->assertDontSee('bakery downtown')
            ->assertDontSee('matcha tea');

        Http::assertSentCount(2);

        // Another query over the same month range reuses the cached multi-page scan.
        $this->get("/locations/{$this->location->id}/keywords?start_month=2026-09&end_month=2026-11&q=matcha")
            ->assertOk()
            ->assertSee('matcha tea')
            ->assertDontSee('Espresso Bar');

        Http::assertSentCount(2);
    }

    public function test_search_keywords_rejects_invalid_month_ranges(): void
    {
        $this->get("/locations/{$this->location->id}/keywords?start_month=2026-11&end_month=2026-09")
            ->assertRedirect("/locations/{$this->location->id}/keywords")
            ->assertSessionHasErrors('end_month');

        $this->get("/locations/{$this->location->id}/keywords?start_month=2024-01&end_month=2024-03")
            ->assertRedirect("/locations/{$this->location->id}/keywords")
            ->assertSessionHasErrors('start_month');

        Http::assertNothingSent();
    }

    public function test_performance_and_keywords_handle_api_errors_and_disconnected_google(): void
    {
        Http::fake([
            'businessprofileperformance.googleapis.com/*' => Http::response([
                'error' => ['message' => 'Business Profile Performance API has not been used.'],
            ], 403),
        ]);

        $this->get("/locations/{$this->location->id}/performance")
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error');

        $this->get("/locations/{$this->location->id}/keywords")
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error');

        // Disconnecting Google blocks access even if data was cached earlier.
        $this->user->connection()->delete();
        $this->user->unsetRelation('connection');

        $this->get("/locations/{$this->location->id}/performance")
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error', 'Connect Google first.');

        $this->get("/locations/{$this->location->id}/keywords")
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error', 'Connect Google first.');
    }
}
