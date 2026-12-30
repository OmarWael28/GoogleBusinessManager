<?php
namespace Database\Seeders;

use App\Models\AnalyticsProperty;
use App\Models\Location;
use App\Models\Media;
use App\Models\ScheduledPost;
use App\Models\User;
use App\Services\GoogleOAuth;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        Cache::put('scheduler-heartbeat', now()->timestamp, now()->addDay());
        $user = User::updateOrCreate(['google_sub' => 'demo-user-001'], [
            'email' => 'demo@nileroast.example',
            'name' => 'Alex Rivera (Demo)',
            'avatar' => null,
        ]);

        $user->connection()->updateOrCreate([], [
            'access_token' => 'demo-access-token',
            'refresh_token' => 'demo-refresh-token',
            'expires_at' => now()->addYear(),
            'scopes' => 'openid email profile '.GoogleOAuth::BUSINESS.' '.GoogleOAuth::ANALYTICS,
        ]);

        $mainSite = AnalyticsProperty::updateOrCreate(
            ['user_id' => $user->id, 'name' => 'properties/418290311'],
            [
                'account_name' => 'accounts/demo-ga-1',
                'account_title' => 'Nile Roast Digital',
                'title' => 'nileroast.com — Main Website',
                'property_type' => 'PROPERTY_TYPE_ORDINARY',
                'removed_at' => null,
            ],
        );

        $storeSite = AnalyticsProperty::updateOrCreate(
            ['user_id' => $user->id, 'name' => 'properties/418290784'],
            [
                'account_name' => 'accounts/demo-ga-1',
                'account_title' => 'Nile Roast Digital',
                'title' => 'shop.nileroast.com — Online Store',
                'property_type' => 'PROPERTY_TYPE_ORDINARY',
                'removed_at' => null,
            ],
        );

        $downtown = Location::updateOrCreate(
            ['user_id' => $user->id, 'name' => 'locations/demo-downtown'],
            [
                'account_name' => 'accounts/demo-100',
                'account_title' => 'Nile Roast Hospitality',
                'title' => 'Nile Roast Coffee — Downtown',
                'address' => '14 Talaat Harb St, Cairo',
                'analytics_property_id' => $mainSite->id,
                'removed_at' => null,
            ],
        );

        Location::updateOrCreate(
            ['user_id' => $user->id, 'name' => 'locations/demo-zamalek'],
            [
                'account_name' => 'accounts/demo-100',
                'account_title' => 'Nile Roast Hospitality',
                'title' => 'Nile Roast Coffee — Zamalek',
                'address' => '28 26th of July Corridor, Cairo',
                'analytics_property_id' => $mainSite->id,
                'removed_at' => null,
            ],
        );

        Location::updateOrCreate(
            ['user_id' => $user->id, 'name' => 'locations/demo-roastery'],
            [
                'account_name' => 'accounts/demo-100',
                'account_title' => 'Nile Roast Hospitality',
                'title' => 'Nile Roast Micro-Roastery',
                'address' => '5 Industrial Craft Park, New Cairo',
                'analytics_property_id' => $storeSite->id,
                'removed_at' => null,
            ],
        );

        // Create a sample sanitized PNG so the Images page displays a real preview.
        $samplePath = 'posts/demo-espresso-banner.png';
        if (! Storage::disk('public')->exists($samplePath) && function_exists('imagecreatetruecolor')) {
            $im = imagecreatetruecolor(400, 260);
            $bg = imagecolorallocate($im, 15, 107, 92);
            $gold = imagecolorallocate($im, 242, 181, 48);
            $cream = imagecolorallocate($im, 243, 246, 245);
            imagefilledrectangle($im, 0, 0, 400, 260, $bg);
            imagefilledellipse($im, 200, 130, 140, 140, $gold);
            imagefilledellipse($im, 200, 130, 96, 96, $cream);
            ob_start();
            imagepng($im);
            Storage::disk('public')->put($samplePath, ob_get_clean());
        }
        Media::firstOrCreate(['user_id' => $user->id, 'path' => $samplePath]);

        if (ScheduledPost::where('user_id', $user->id)->count() === 0) {
            ScheduledPost::create([
                'user_id' => $user->id,
                'location_id' => $downtown->id,
                'payload' => [
                    'languageCode' => 'en',
                    'topicType' => 'STANDARD',
                    'summary' => 'Fresh batch of Colombia Huila espresso just came off the roaster. Stop by Downtown for a tasting!',
                ],
                'publish_at' => now()->subDays(2),
                'status' => 'published',
                'google_name' => 'accounts/demo-100/locations/demo-downtown/localPosts/live-1',
            ]);
            ScheduledPost::create([
                'user_id' => $user->id,
                'location_id' => $downtown->id,
                'payload' => [
                    'languageCode' => 'en',
                    'topicType' => 'EVENT',
                    'summary' => 'New Year Weekend Latte Art Throwdown — sign up at the bar to compete or watch live.',
                    'event' => ['title' => 'Latte Art Throwdown'],
                ],
                'publish_at' => now()->addDays(2),
                'status' => 'pending',
            ]);
            ScheduledPost::create([
                'user_id' => $user->id,
                'location_id' => $downtown->id,
                'payload' => [
                    'languageCode' => 'en',
                    'topicType' => 'OFFER',
                    'summary' => 'Buy any 250g bag of single-origin beans and get a complimentary drip coffee.',
                    'offer' => ['couponCode' => 'BEANS2027'],
                    'media' => [['mediaFormat' => 'PHOTO', 'sourceUrl' => 'https://demo.example.com/storage/'.$samplePath]],
                ],
                'publish_at' => now()->subHours(3),
                'status' => 'failed',
                'error' => 'Sample failed post (click "Try again" to test retrying into demo Google Posts).',
            ]);
        }
    }
}
