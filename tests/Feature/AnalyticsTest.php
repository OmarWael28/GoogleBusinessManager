<?php
namespace Tests\Feature;

use App\Contracts\AnalyticsProvider;
use App\Models\AnalyticsProperty;
use App\Models\Location;
use App\Models\User;
use App\Services\GoogleAnalytics;
use App\Services\GoogleOAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Location $location;
    private AnalyticsProperty $property;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-30 12:00:00 UTC');
        $this->user = User::create(['google_sub' => '1', 'email' => 'a@example.com', 'name' => 'A']);
        $this->user->connection()->create([
            'access_token' => 'tok',
            'refresh_token' => 'ref',
            'expires_at' => now()->addHour(),
            'scopes' => GoogleOAuth::BUSINESS.' '.GoogleOAuth::ANALYTICS,
        ]);
        $this->location = Location::create([
            'user_id' => $this->user->id,
            'account_name' => 'accounts/1',
            'account_title' => 'Acme',
            'name' => 'locations/1',
            'title' => 'Downtown Cafe',
        ]);
        $this->property = AnalyticsProperty::create([
            'user_id' => $this->user->id,
            'account_name' => 'accounts/100',
            'account_title' => 'Acme Web',
            'name' => 'properties/123456',
            'title' => 'Acme Main Site',
            'property_type' => 'PROPERTY_TYPE_ORDINARY',
        ]);
        $this->actingAs($this->user);
    }

    private function fakeBatchPayload(): array
    {
        return [
            'reports' => [
                [
                    'rows' => [[
                        'metricValues' => [
                            ['value' => '1240'],
                            ['value' => '910'],
                            ['value' => '1580'],
                            ['value' => '4210'],
                            ['value' => '0.685'],
                            ['value' => '135'],
                            ['value' => '42'],
                        ],
                    ]],
                ],
                [
                    'rows' => [
                        [
                            'dimensionValues' => [['value' => '20261229']],
                            'metricValues' => [['value' => '640'], ['value' => '810'], ['value' => '2100'], ['value' => '22']],
                        ],
                        [
                            'dimensionValues' => [['value' => '20261228']],
                            'metricValues' => [['value' => '600'], ['value' => '770'], ['value' => '2110'], ['value' => '20']],
                        ],
                    ],
                ],
                [
                    'rows' => [
                        [
                            'dimensionValues' => [['value' => 'Organic Search']],
                            'metricValues' => [['value' => '1000'], ['value' => '800'], ['value' => '0.72'], ['value' => '30']],
                        ],
                        [
                            'dimensionValues' => [['value' => 'Direct']],
                            'metricValues' => [['value' => '580'], ['value' => '440'], ['value' => '0.62'], ['value' => '12']],
                        ],
                    ],
                ],
                [
                    'rows' => [
                        [
                            'dimensionValues' => [['value' => '/menu']],
                            'metricValues' => [['value' => '1950'], ['value' => '720'], ['value' => '0.74']],
                        ],
                    ],
                ],
                [
                    'rows' => [
                        [
                            'dimensionValues' => [['value' => 'mobile']],
                            'metricValues' => [['value' => '880'], ['value' => '1100']],
                        ],
                        [
                            'dimensionValues' => [['value' => 'desktop']],
                            'metricValues' => [['value' => '360'], ['value' => '480']],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_oauth_connect_requests_both_scopes_and_callback_tracks_granular_scopes(): void
    {
        $redirect = $this->get('/google/connect')->assertRedirect();
        $location = $redirect->headers->get('Location');
        $this->assertStringContainsString(rawurlencode(GoogleOAuth::BUSINESS), $location);
        $this->assertStringContainsString(rawurlencode(GoogleOAuth::ANALYTICS), $location);

        // User grants only Analytics on the consent screen.
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'a2',
                'refresh_token' => 'r2',
                'expires_in' => 3600,
                'scope' => 'openid email '.GoogleOAuth::ANALYTICS,
            ]),
            'openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => '1',
                'email' => 'a@example.com',
                'name' => 'A',
            ]),
        ]);

        $this->withSession(['oauth' => ['state' => 'st', 'business' => true]])
            ->get('/auth/google/callback?state=st&code=c1')
            ->assertRedirect('/dashboard')
            ->assertSessionHas('status');

        $conn = $this->user->connection()->first();
        $this->assertTrue($conn->hasAnalyticsAccess());
        $this->assertFalse($conn->hasBusinessAccess());

        $this->get('/settings')
            ->assertOk()
            ->assertSee('Google Business Profile: not connected')
            ->assertSee('Google Analytics (GA4): authorized');
    }

    public function test_analytics_sync_loads_properties_and_marks_removed_ones(): void
    {
        Http::fake([
            'analyticsadmin.googleapis.com/v1beta/accountSummaries*pageToken=p2*' => Http::response([
                'accountSummaries' => [
                    [
                        'account' => 'accounts/200',
                        'displayName' => 'Second Org',
                        'propertySummaries' => [
                            ['property' => 'properties/999', 'displayName' => 'Blog Site', 'propertyType' => 'PROPERTY_TYPE_ORDINARY'],
                        ],
                    ],
                ],
            ]),
            'analyticsadmin.googleapis.com/v1beta/accountSummaries*' => Http::response([
                'accountSummaries' => [
                    [
                        'account' => 'accounts/100',
                        'displayName' => 'Acme Web',
                        'propertySummaries' => [
                            ['property' => 'properties/123456', 'displayName' => 'Acme Updated', 'propertyType' => 'PROPERTY_TYPE_ORDINARY'],
                        ],
                    ],
                ],
                'nextPageToken' => 'p2',
            ]),
        ]);

        $this->post('/analytics/sync')
            ->assertRedirect('/analytics')
            ->assertSessionHas('status', 'Loaded 2 Google Analytics property(ies).');

        $this->assertSame('Acme Updated', $this->property->fresh()->title);
        $this->assertDatabaseHas('analytics_properties', ['user_id' => $this->user->id, 'name' => 'properties/999', 'removed_at' => null]);

        $this->get('/analytics')->assertOk()->assertSee('Acme Updated')->assertSee('Blog Site');
    }

    public function test_analytics_sync_marks_missing_properties_removed(): void
    {
        Http::fake([
            'analyticsadmin.googleapis.com/v1beta/accountSummaries*' => Http::response(['accountSummaries' => []]),
        ]);

        $this->post('/analytics/sync')->assertRedirect('/analytics');
        $this->assertNotNull($this->property->fresh()->removed_at);
    }

    public function test_analytics_report_batches_five_reports_renders_kpis_and_realtime(): void
    {
        Http::fake([
            'analyticsdata.googleapis.com/v1beta/properties/123456:batchRunReports' => Http::response($this->fakeBatchPayload()),
            'analyticsdata.googleapis.com/v1beta/properties/123456:runRealtimeReport' => Http::response([
                'rows' => [['metricValues' => [['value' => '7']]]],
            ]),
        ]);

        $this->get("/analytics/{$this->property->id}?start=2026-12-28&end=2026-12-29")
            ->assertOk()
            ->assertSee('Acme Main Site')
            ->assertSee('Active now (30m)')
            ->assertSee('1,240')
            ->assertSee('68.5%')
            ->assertSee('2m 15s')
            ->assertSee('42')
            ->assertSee('Organic Search')
            ->assertSee('/menu')
            ->assertSee('Mobile')
            ->assertSee('2026-12-29');

        Http::assertSent(function (HttpRequest $req) {
            if (! str_ends_with($req->url(), '/properties/123456:batchRunReports')) {
                return false;
            }
            $requests = $req->data()['requests'] ?? [];

            return count($requests) === 5
                && $requests[0]['dateRanges'][0] === ['startDate' => '2026-12-28', 'endDate' => '2026-12-29']
                && in_array(['name' => 'keyEvents'], $requests[0]['metrics'], true)
                && $requests[2]['dimensions'][0]['name'] === 'sessionDefaultChannelGroup'
                && $requests[3]['dimensions'][0]['name'] === 'pagePath'
                && $requests[4]['dimensions'][0]['name'] === 'deviceCategory';
        });
    }

    public function test_analytics_report_degrades_gracefully_when_realtime_fails(): void
    {
        Http::fake([
            'analyticsdata.googleapis.com/v1beta/properties/123456:batchRunReports' => Http::response($this->fakeBatchPayload()),
            'analyticsdata.googleapis.com/v1beta/properties/123456:runRealtimeReport' => Http::response([], 503),
        ]);

        $this->get("/analytics/{$this->property->id}?preset=7")
            ->assertOk()
            ->assertSee('1,240')
            ->assertDontSee('Active now (30m)');
    }

    public function test_analytics_report_caches_results_and_refresh_bypasses_cache(): void
    {
        Http::fake([
            'analyticsdata.googleapis.com/v1beta/properties/123456:batchRunReports' => Http::response($this->fakeBatchPayload()),
            'analyticsdata.googleapis.com/v1beta/properties/123456:runRealtimeReport' => Http::response(['rows' => []]),
        ]);

        $this->get("/analytics/{$this->property->id}?preset=7")->assertOk();
        $this->get("/analytics/{$this->property->id}?preset=7")->assertOk();
        Http::assertSentCount(2);

        $this->get("/analytics/{$this->property->id}?preset=7&refresh=1")->assertOk();
        Http::assertSentCount(4);
    }

    public function test_analytics_report_rejects_invalid_date_ranges(): void
    {
        $this->get("/analytics/{$this->property->id}?start=2026-12-20&end=2026-12-10")
            ->assertRedirect("/analytics/{$this->property->id}")
            ->assertSessionHasErrors('end');

        $this->get("/analytics/{$this->property->id}?start=2010-01-01&end=2010-01-10")
            ->assertRedirect("/analytics/{$this->property->id}")
            ->assertSessionHasErrors('start');

        Http::assertNothingSent();
    }

    public function test_legacy_connection_without_analytics_scope_prompts_reconnect_and_keeps_business_access(): void
    {
        $this->user->connection->update(['scopes' => null]);
        $this->user->unsetRelation('connection');

        $this->assertTrue($this->user->connection->hasBusinessAccess());
        $this->assertFalse($this->user->connection->hasAnalyticsAccess());

        $this->get('/analytics')->assertOk()->assertSee('Google Analytics is not authorized yet.');
        $this->post('/analytics/sync')->assertRedirect()->assertSessionHas('error');
        $this->get("/analytics/{$this->property->id}")->assertRedirect('/analytics')->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_location_can_be_linked_and_unlinked_to_owned_analytics_property(): void
    {
        $this->from('/locations')
            ->patch("/locations/{$this->location->id}/analytics-property", ['analytics_property_id' => $this->property->id])
            ->assertRedirect('/locations')
            ->assertSessionHas('status');

        $this->assertSame($this->property->id, $this->location->fresh()->analytics_property_id);

        Http::fake([
            'businessprofileperformance.googleapis.com/*' => Http::response(['multiDailyMetricTimeSeries' => []]),
        ]);
        $this->get("/locations/{$this->location->id}/performance")
            ->assertOk()
            ->assertSee('Website Analytics')
            ->assertSee("/analytics/{$this->property->id}");

        $this->from('/locations')
            ->patch("/locations/{$this->location->id}/analytics-property", ['analytics_property_id' => ''])
            ->assertRedirect('/locations');
        $this->assertNull($this->location->fresh()->analytics_property_id);
    }

    public function test_analytics_provider_is_bound(): void
    {
        $this->assertInstanceOf(GoogleAnalytics::class, app(AnalyticsProvider::class));
    }
}
