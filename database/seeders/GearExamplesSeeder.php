<?php

namespace Database\Seeders;

use App\Models\Paddle;
use App\Models\PaddleBrand;
use App\Models\PaddleGuide;
use App\Models\PaddleShop;
use Illuminate\Database\Seeder;

/**
 * The example paddles, shops and guide from design/gear, so the gear pages have something
 * to show while the real catalogue is entered. Everything is saved as a DRAFT: the specs,
 * prices and shop links are the design's sample values and must be checked before anyone
 * publishes them. Links go to each shop’s paddle range for the same reason.
 *
 * Not part of DatabaseSeeder. Run it on purpose:
 *   php artisan db:seed --class=GearExamplesSeeder
 * Running it again changes nothing that already exists.
 */
class GearExamplesSeeder extends Seeder
{
    private const NOTE = 'Example from the design. Check every detail before publishing.';

    public function run(): void
    {
        $brands = collect([
            'JOOLA' => ['origin' => 'USA', 'is_australian' => false],
            'Six Zero' => ['origin' => 'Australian brand, Sunshine Coast', 'is_australian' => true],
            'Obelisk' => ['origin' => null, 'is_australian' => false],
            'Head' => ['origin' => 'Austria', 'is_australian' => false],
        ])->map(fn (array $data, string $name) => PaddleBrand::firstOrCreate(['name' => $name], $data));

        // Real Australian shops. Each "Buy" link goes to the shop's own paddle range.
        $shops = collect([
            'JOOLA Australia' => ['brand_id' => $brands['JOOLA']->id, 'location' => 'NSW', 'website' => 'https://joola.com.au/collections/pickleball-paddles'],
            'Six Zero' => ['brand_id' => $brands['Six Zero']->id, 'location' => 'Sunshine Coast', 'website' => 'https://sixzeropickleball.com'],
            'MyPickleball' => ['promo_code' => 'DINK10', 'promo_text' => '10% off', 'website' => 'https://mypickleball.com.au'],
            'TennisGear' => ['website' => 'https://tennisgear.com.au/collections/pickleball-paddles'],
            'Tennis Warehouse' => ['website' => 'https://tenniswarehouse.com.au/racquets/pickleball-paddles.html'],
        ])->map(fn (array $data, string $name) => PaddleShop::firstOrCreate(['name' => $name], $data));

        $paddles = collect($this->paddles())->map(function (array $data) use ($brands, $shops) {
            $prices = $data['prices'];
            unset($data['prices']);

            $paddle = Paddle::firstOrNew(['brand_id' => $brands[$data['brand']]->id, 'name' => $data['name']]);
            if ($paddle->exists) {
                return $paddle;
            }

            $paddle->fill(collect($data)->except('brand')->all() + ['status' => 'draft', 'summary' => self::NOTE]);
            $paddle->save();

            foreach ($prices as $shop => [$dollars, $inStock, $onSale]) {
                $paddle->prices()->create([
                    'shop_id' => $shops[$shop]->id,
                    'price_cents' => (int) round($dollars * 100),
                    'url' => $shops[$shop]->website,
                    'in_stock' => $inStock,
                    'on_sale' => $onSale,
                    'checked_at' => '2026-11-19',
                ]);
            }

            return $paddle;
        })->keyBy('name');

        $guide = PaddleGuide::firstOrCreate(['short_title' => 'Beginners on a budget'], [
            'title' => 'Best paddles for a beginner pickleball player on a budget',
            'status' => 'draft',
            'standfirst' => 'Paddles under $130 that are sold in Australia today, scored on the same five measures.',
            'intro' => self::NOTE."\n\nWho this list is for, what “budget” means here, and what a beginner should and shouldn’t pay for.",
            'closing_title' => 'Buying tips for your first proper paddle',
            'closing' => 'Closing section: buying tips for a first proper paddle.',
        ]);

        if ($guide->items()->doesntExist()) {
            $picks = ['Quartz' => 'best overall', 'Agassi Edge 16mm' => 'softest touch', 'Graf Edge 16mm' => 'spin', 'Radical Pro' => 'forgiving, ex-tennis players', 'Argyle' => 'spin on a tight budget'];
            $position = 1;
            foreach ($picks as $name => $label) {
                $guide->items()->create(['paddle_id' => $paddles[$name]->id, 'position' => $position++, 'label' => $label, 'writeup' => 'Write-up for this paddle in this guide.']);
            }
        }
    }

    private function paddles(): array
    {
        $joolaHybrid = ['weight_g' => 222, 'core_mm' => 16, 'core_type' => 'honeycomb', 'core_detail' => 'Polymer honeycomb', 'shape' => 'hybrid',
            'length_in' => 16.5, 'width_in' => 7.5, 'handle_in' => 5.5, 'approvals' => 'USAP, UPA-A', 'usap_approved' => true, 'rrp_cents' => 11196,
            'levels' => ['beginner', 'intermediate'], 'score_power' => 5, 'score_hand_speed' => 5.5, 'score_forgiveness' => 6.5];

        return [
            [
                'brand' => 'Six Zero', 'name' => 'Quartz', 'levels' => ['beginner', 'intermediate'],
                'intro' => 'A light, forgiving raw carbon paddle from an Australian brand, for under $100. Best for social and club players moving up from a starter paddle who want quicker hands at the kitchen and a softer dink, without paying for a pro model.',
                'weight_g' => 224, 'weight_tolerance_g' => 10, 'core_mm' => 15, 'core_type' => 'honeycomb', 'core_detail' => 'Polypropylene honeycomb',
                'face' => 'raw_carbon', 'face_detail' => 'Raw T300 textured carbon', 'shape' => 'widebody', 'length_in' => 16.0, 'width_in' => 7.9,
                'handle_in' => 5.0, 'grip_in' => 4.25, 'swing_weight' => 108, 'twist_weight' => 6.4, 'approvals' => 'USA Pickleball approved',
                'usap_approved' => true, 'cover_included' => false, 'rrp_cents' => 9999,
                'colours' => '6 colours: Citrine Yellow, Prasiolite Green, Rose Pink, Smoky Grey, Amethyst Purple, Crystal White',
                'score_power' => 5, 'score_control' => 6.5, 'score_spin' => 6.5, 'score_hand_speed' => 7.5, 'score_forgiveness' => 7,
                'pros' => ['Quick in hands battles', 'Big, forgiving sweet spot', 'Grippy face for the price', 'Australian brand and support'],
                'cons' => ['Drives need a full swing', 'No cover in the box', 'Standard 5" handle, tight for two hands'],
                'good_for' => ['You play social or club doubles two or three times a week', 'Your starter paddle feels dead and you want more feel', 'You win points at the kitchen, not from the baseline', 'You want change from $100'],
                'look_elsewhere' => ['You hit hard drives and want free power', 'You use a two-handed backhand', 'You are already 3.5+ and chasing a thermoformed paddle'],
                'review' => "Most people buy their first proper paddle after a few months of social play. The starter paddle starts to feel clunky, the ball flies off it, and the better players at the club all seem to have something with a matte carbon face. The Quartz is built for that moment.\n\nIt pairs a raw T300 carbon face with a 15 mm polypropylene honeycomb core. That is a middle-of-the-road core: thick enough to soak up pace when someone speeds the ball at you, thin enough that a short punch volley still has some life. At 224 g with a swing weight of 108, it moves quickly in front of your body, which is where most club doubles points are won.",
                'who_uses' => 'You’ll mostly see it in the hands of players who have been playing for six months to two years, rated somewhere around 2.5 to 3.4. Lots of them came from tennis or squash and like a paddle that reacts quickly. It’s also common with older players who want something light that won’t tire the arm over a two-hour social session.',
                'faqs' => [['question' => 'Is the Quartz good for a complete beginner?', 'answer' => 'Yes, if you’ve played a few sessions and know you’ll stick with it. If you’re still trying the sport, a fibreglass paddle under $70 is fine.']],
                'prices' => ['TennisGear' => [79.99, true, true], 'Six Zero' => [99.99, true, false], 'MyPickleball' => [99.99, true, false], 'Tennis Warehouse' => [99.99, true, false]],
            ],
            [
                'brand' => 'JOOLA', 'name' => 'Graf Edge 16mm', ...$joolaHybrid,
                'face' => 'raw_carbon', 'face_detail' => 'Raw carbon (T700)', 'score_control' => 7, 'score_spin' => 8,
                'intro' => 'Spin and touch with enough pop for drives.',
                'prices' => ['JOOLA Australia' => [110.00, true, false], 'MyPickleball' => [110.00, true, false]],
            ],
            [
                'brand' => 'JOOLA', 'name' => 'Agassi Edge 16mm', ...$joolaHybrid,
                'face' => 'carbon', 'face_detail' => 'Carbon fibre', 'score_control' => 7, 'score_spin' => 6.5,
                'intro' => 'Same shape as the Graf, with a softer textured face.',
                'prices' => ['JOOLA Australia' => [110.00, true, false], 'MyPickleball' => [110.00, true, false]],
            ],
            [
                'brand' => 'Obelisk', 'name' => 'Argyle', 'levels' => ['beginner', 'intermediate'],
                'score_power' => 5, 'score_control' => 6.5, 'score_spin' => 8, 'score_hand_speed' => 6, 'score_forgiveness' => 6,
                'prices' => ['MyPickleball' => [67.96, true, false]],
            ],
            [
                'brand' => 'Head', 'name' => 'Radical Pro', 'levels' => ['beginner', 'intermediate'],
                'score_power' => 6, 'score_control' => 6, 'score_spin' => 5.5, 'score_hand_speed' => 6, 'score_forgiveness' => 7,
                'prices' => ['TennisGear' => [78.75, true, false]],
            ],
        ];
    }
}
