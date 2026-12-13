<?php

namespace Database\Seeders;

use App\Models\Paddle;
use App\Models\PaddleBrand;
use App\Models\PaddleGuide;
use App\Models\PaddleShop;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * TEST DATA for the gear pages: enough published paddles, prices, reviews, questions and a
 * full "Top 8" guide that the Paddle Finder, its results, the paddle review pages and the
 * guide page show real results while we build and test them.
 *
 * - The five paddles from the design (Six Zero Quartz, JOOLA Graf Edge and Agassi Edge,
 *   Obelisk Argyle, Head Radical Pro) keep the design's values; anything the design didn't
 *   give is filled in so the page isn't empty, and must be checked before real use.
 * - Ironbark, Saltbush, Southerly and Bluegum are made-up brands, so the finder has paddles
 *   at every level and budget. They are not real products.
 * - Shop links go to each shop’s own paddle range, not the paddle itself.
 *
 * Local and staging only: it refuses to run in production.
 *   php artisan db:seed --class=GearDemoSeeder
 * Running it again updates the same records rather than adding more.
 */
class GearDemoSeeder extends Seeder
{
    private const CHECKED = '2026-12-11';

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('The starter paddles are for building the site and don’t run on the live site.');

            return;
        }

        $brands = collect([
            'JOOLA' => ['origin' => 'USA', 'is_australian' => false, 'website' => 'https://joola.com.au'],
            'Six Zero' => ['origin' => 'Australian brand, Sunshine Coast', 'is_australian' => true, 'website' => 'https://sixzeropickleball.com'],
            'Obelisk' => ['origin' => 'USA', 'is_australian' => false],
            'Head' => ['origin' => 'Austria', 'is_australian' => false],
            // Made up for testing.
            'Ironbark' => ['origin' => 'Australian brand, Geelong', 'is_australian' => true],
            'Saltbush' => ['origin' => 'Australian brand, Fremantle', 'is_australian' => true],
            'Southerly' => ['origin' => 'New Zealand', 'is_australian' => false],
            'Bluegum' => ['origin' => 'Australian brand, Hobart', 'is_australian' => true],
        ])->map(fn (array $data, string $name) => tap(PaddleBrand::firstOrCreate(['name' => $name], $data))->update($data));

        // Real Australian shops. Each "Buy" link goes to the shop's own paddle range.
        $shops = collect([
            'JOOLA Australia' => ['brand_id' => $brands['JOOLA']->id, 'location' => 'NSW', 'website' => 'https://joola.com.au/collections/pickleball-paddles'],
            'Six Zero' => ['brand_id' => $brands['Six Zero']->id, 'location' => 'Sunshine Coast', 'website' => 'https://sixzeropickleball.com'],
            'MyPickleball' => ['location' => 'NSW', 'promo_code' => 'DINK10', 'promo_text' => '10% off', 'website' => 'https://mypickleball.com.au'],
            'TennisGear' => ['location' => 'VIC', 'website' => 'https://tennisgear.com.au/collections/pickleball-paddles'],
            'Tennis Warehouse' => ['website' => 'https://tenniswarehouse.com.au/racquets/pickleball-paddles.html'],
        ])->map(fn (array $data, string $name) => tap(PaddleShop::firstOrCreate(['name' => $name], $data))->update($data));

        $paddles = collect($this->paddles())->mapWithKeys(function (array $data) use ($brands, $shops) {
            $prices = $data['prices'];
            $extra = array_intersect_key($data, array_flip(['questions', 'reviews']));
            $data = collect($data)->except(['brand', 'prices', 'questions', 'reviews'])->all();

            $paddle = Paddle::firstOrNew(['brand_id' => $brands[$data['brand_name'] ?? '']->id ?? null, 'name' => $data['name']]);
            unset($data['brand_name']);
            $paddle->fill($data + ['status' => 'published']);
            $paddle->published_at ??= now();
            $paddle->save();

            // Prices: exactly the ones listed here.
            $paddle->prices()->whereNotIn('shop_id', collect($prices)->keys()->map(fn ($shop) => $shops[$shop]->id))->delete();
            foreach ($prices as $shop => [$dollars, $inStock, $onSale]) {
                $paddle->prices()->updateOrCreate(['shop_id' => $shops[$shop]->id], [
                    'price_cents' => (int) round($dollars * 100),
                    'url' => $shops[$shop]->website,
                    'in_stock' => $inStock,
                    'on_sale' => $onSale,
                    'checked_at' => self::CHECKED,
                ]);
            }

            foreach ($extra['questions'] ?? [] as [$question, $answer]) {
                $paddle->questions()->updateOrCreate(['question' => $question], ['answer' => $answer, 'published' => true]);
            }
            foreach ($extra['reviews'] ?? [] as [$level, $usedFor, $state, $rating, $body, $monthsAgo]) {
                $review = $paddle->reviews()->updateOrCreate(['body' => $body], ['level' => $level, 'used_for' => $usedFor, 'state' => $state, 'rating' => $rating, 'published' => true]);
                $review->forceFill(['created_at' => Carbon::parse(self::CHECKED)->subMonths($monthsAgo)])->saveQuietly();
            }

            return [$paddle->name => $paddle];
        });

        $this->guide($paddles->all());

        $this->command?->info('Starter gear: '.$paddles->count().' published paddles, 1 published guide.');
    }

    /** "Top 8 paddles for a beginner pickleball player on a budget", as in the design. */
    private function guide(array $paddles): void
    {
        $guide = PaddleGuide::firstOrNew(['short_title' => 'Beginners on a budget']);
        $guide->fill([
            'title' => 'Top 8 paddles for a beginner pickleball player on a budget',
            'status' => 'published',
            'standfirst' => 'Eight paddles under $130 that are sold in Australia today, scored on the same five measures.',
            'intro' => "This list is for players who have done a few come-and-try sessions, know they’re going to keep playing, and want a paddle of their own without spending pro-paddle money.\n\n“Budget” here means a best price under $130 at an Australian shop on the day we checked. At that price you should expect a carbon or fibreglass face, a polymer honeycomb core and a sweet spot that forgives an off-centre hit. You shouldn’t be paying extra for a thermoformed edge, a foam core or a signature name: those help players who already have the strokes to use them.",
            'closing_title' => 'Buying tips for your first proper paddle',
            'closing' => "Hold it before you buy if you can. Most clubs keep a box of spare paddles to try, and five minutes of dinking tells you more about weight and grip size than any spec sheet.\n\nWeight matters more than brand. Between 215 g and 230 g suits most new players: light enough to react at the kitchen, heavy enough to block a hard drive. If your elbow or wrist complains, go lighter and look for a 16 mm core.\n\nDon’t chase spin numbers yet. A grippy raw carbon face is nice, but at this stage most points are won by getting the ball back low and deep. Control and forgiveness will win you more games than spin.\n\nCheck the grip size. Most paddles come with a 4 1/4\" grip; if your hands are small, an overgrip can only make it bigger, so start with the smaller size.",
            'faqs' => [
                ['question' => 'How much should a beginner spend on a pickleball paddle?', 'answer' => 'Between $60 and $130 buys a paddle that will last you your first year or two. Spending more mostly buys features that help experienced players.'],
                ['question' => 'Is a heavier paddle better for beginners?', 'answer' => 'Not usually. A mid-weight paddle, 215 g to 230 g, is easier to react with at the kitchen and kinder on the arm.'],
                ['question' => 'Do I need a USA Pickleball approved paddle?', 'answer' => 'Only for sanctioned tournaments. Every paddle on this list is approved, so you won’t need a new one if you start playing in events.'],
            ],
        ]);
        $guide->published_at ??= now();
        $guide->save();

        $picks = [
            ['Quartz', 'best overall', 'The Quartz is the paddle we’d hand most new club players. It’s light enough to react in a fast exchange at the kitchen, the widebody shape gives a big sweet spot, and the raw carbon face grips the ball better than anything else at this price. Drives need a full swing, so skip it if you want free power from the baseline.'],
            ['Agassi Edge 16mm', 'softest touch', 'The softest paddle on the list. The 16 mm core soaks up pace, so blocks and resets drop short instead of floating back. It shares the Graf’s hybrid shape and handle, with a smoother face that trades a little spin for feel.'],
            ['Graf Edge 16mm', 'spin', 'If you came from tennis and like to roll your drives, the Graf’s raw T700 face gives you the most bite here. It’s still a 16 mm paddle, so you keep a soft dink. The one catch is price: it sits at the top of this budget.'],
            ['Radical Pro', 'forgiving, ex-tennis players', 'Head’s Radical Pro feels familiar to tennis players: a little head-heavy, solid on drives, and forgiving when you mistime one. It’s a good first paddle for someone who likes to hit through the ball rather than touch it.'],
            ['Argyle', 'spin on a tight budget', 'The cheapest way into a grippy face. The Argyle won’t win any power contests, but it spins well for under $70 and the hybrid shape suits players who like a bit of reach.'],
            ['Drift', 'kindest on the arm', 'A light fibreglass widebody with a thick core. It’s the paddle to try if your elbow or wrist has been sore, and the biggest sweet spot on this list makes it very hard to frame a ball.'],
            ['Wattle', 'first paddle under $60', 'If you’re not sure you’ll stick with the game, the Wattle is enough paddle for social play and costs less than a term of lessons. Expect it to feel lively rather than precise.'],
            ['Sprout', 'room to grow', 'A carbon hybrid that’s easy to use now and still useful once you reach 3.0. It doesn’t do anything spectacularly, but it does nothing badly either.'],
        ];

        $keep = [];
        foreach ($picks as $position => [$name, $label, $writeup]) {
            $paddleId = $paddles[$name]->id;
            $keep[] = $paddleId;
            $guide->items()->updateOrCreate(['paddle_id' => $paddleId], ['position' => $position + 1, 'label' => $label, 'writeup' => $writeup]);
        }
        $guide->items()->whereNotIn('paddle_id', $keep)->delete();
    }

    private function paddles(): array
    {
        $joola = ['brand_name' => 'JOOLA', 'weight_g' => 222, 'core_mm' => 16, 'core_type' => 'honeycomb', 'core_detail' => 'Polymer honeycomb', 'shape' => 'hybrid',
            'length_in' => 16.5, 'width_in' => 7.5, 'handle_in' => 5.5, 'approvals' => 'USAP, UPA-A', 'usap_approved' => true, 'cover_included' => true, 'rrp_cents' => 11196,
            'levels' => ['beginner', 'intermediate'], 'score_power' => 5, 'score_hand_speed' => 5.5, 'score_forgiveness' => 6.5];

        return [
            // From the design.
            [
                'brand_name' => 'Six Zero', 'name' => 'Quartz', 'levels' => ['beginner', 'intermediate'],
                'summary' => 'Quickest hands, most forgiving, lowest price',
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
                'review' => "Most people buy their first proper paddle after a few months of social play. The starter paddle starts to feel clunky, the ball flies off it, and the better players at the club all seem to have something with a matte carbon face. The Quartz is built for that moment.\n\nIt pairs a raw T300 carbon face with a 15 mm polypropylene honeycomb core. That is a middle-of-the-road core: thick enough to soak up pace when someone speeds the ball at you, thin enough that a short punch volley still has some life. At 224 g with a swing weight of 108, it moves quickly in front of your body, which is where most club doubles points are won.\n\nThe widebody shape is the other reason it suits newer players. The sweet spot runs almost to the edge, so a ball you catch off-centre still goes roughly where you meant it to. The trade-off is reach and power: drives from the baseline need a full swing, and players who like to put the ball away will want something longer and heavier.\n\nFor the price, it’s hard to fault. You’re getting a textured carbon face and real hand speed for less than most shops charge for a fibreglass paddle with a famous name on it.",
                'who_uses' => 'You’ll mostly see it in the hands of players who have been playing for six months to two years, rated somewhere around 2.5 to 3.4. Lots of them came from tennis or squash and like a paddle that reacts quickly. It’s also common with older players who want something light that won’t tire the arm over a two-hour social session.',
                'faqs' => [['question' => 'Is the Quartz good for a complete beginner?', 'answer' => 'Yes, if you’ve played a few sessions and know you’ll stick with it. If you’re still trying the sport, a fibreglass paddle under $70 is fine.']],
                'prices' => ['TennisGear' => [79.99, true, true], 'Six Zero' => [99.99, true, false], 'MyPickleball' => [99.99, true, false], 'Tennis Warehouse' => [99.99, true, false]],
                'questions' => [
                    ['Does it come with a cover?', 'No. Six Zero sells covers separately, and most shops will add one for about $15.'],
                    ['Is it allowed in Pickleball Australia tournaments?', 'Yes. It’s USA Pickleball approved, which is what Pickleball Australia events go by.'],
                ],
                'reviews' => [
                    ['beginner', 'months', 'VIC', 5, 'Moved up from a wooden starter paddle and the difference at the kitchen is huge. My dinks actually stay short now. Light enough that my shoulder doesn’t complain after two hours.', 2],
                    ['intermediate', 'half-year', 'QLD', 4, 'Great paddle for the money. Very quick in hand battles. I do find I have to really swing to get pace on third shot drives, so knocking off a star.', 4],
                    ['beginner', 'weeks', 'NSW', 5, 'Bought it on sale from TennisGear. Big sweet spot, nice grip on the face and it looks great in the pink. Would recommend to anyone new.', 1],
                ],
            ],
            [
                ...$joola, 'name' => 'Graf Edge 16mm', 'summary' => 'Spin and touch with enough pop for drives',
                'face' => 'raw_carbon', 'face_detail' => 'Raw carbon (T700)', 'score_control' => 7, 'score_spin' => 8,
                'intro' => 'A raw T700 carbon hybrid that gives newer players real spin without losing the soft feel of a 16 mm core. A strong choice for ex-tennis players who like to roll their drives.',
                'pros' => ['Most spin in its price range', 'Soft, predictable dinks', 'Long 5.5" handle for two-handed backhands', 'Cover included'],
                'cons' => ['Top of the budget range', 'Smaller sweet spot than a widebody', 'Grip size not listed'],
                'good_for' => ['You came from tennis and hit with topspin', 'You want one paddle to grow into up to 3.5', 'You use a two-handed backhand'],
                'look_elsewhere' => ['You want the quickest paddle at the net', 'You’re still mishitting a lot of balls'],
                'review' => "The Graf Edge is the paddle in this price bracket that most feels like a step up. The raw T700 face has a gritty texture that grabs the ball, and you notice it straight away on rolled drives and topspin dinks.\n\nThe 16 mm core keeps things soft. Blocks die in the kitchen rather than popping up, and resets from the transition zone are easier to control than on thinner paddles. Power is middling: you have to supply the swing, but when you do, the ball dips nicely.\n\nThe hybrid shape and 5.5\" handle give a little extra reach and room for two hands, at the cost of a slightly smaller sweet spot than a widebody.",
                'who_uses' => 'Mostly players between 2.8 and 3.5 who play three or more times a week, plenty of them former tennis players. It’s also a common pick for juniors moving onto a full-weight paddle.',
                'prices' => ['JOOLA Australia' => [110.00, true, false], 'MyPickleball' => [110.00, true, false]],
                'questions' => [['Is the Graf Edge the same as the Agassi Edge?', 'Same shape, core and handle. The Graf has a raw T700 face for more spin; the Agassi’s face is smoother and a little softer.']],
                'reviews' => [
                    ['intermediate', 'half-year', 'WA', 5, 'Spin is the real deal. My serves and rolled drives have never dipped like this. Took a couple of weeks to get the dink pace right but now I love it.', 3],
                    ['beginner', 'months', 'SA', 4, 'Lovely paddle, comes with a cover which is a nice touch. A bit pricey but it feels like it will last.', 5],
                ],
            ],
            [
                ...$joola, 'name' => 'Agassi Edge 16mm', 'summary' => 'Same shape as the Graf, softer textured face',
                'face' => 'carbon', 'face_detail' => 'Carbon fibre', 'score_control' => 7, 'score_spin' => 6.5,
                'intro' => 'The softer sibling of the Graf Edge: the same hybrid shape and 16 mm core with a smoother carbon face. Built for players who win points with touch rather than spin.',
                'pros' => ['Very soft at the kitchen', 'Same reach as the Graf', 'Long handle', 'Cover included'],
                'cons' => ['Less spin than the Graf for the same price', 'Not much free power'],
                'good_for' => ['You love a long dink rally', 'You want resets that drop short', 'You play mostly doubles'],
                'look_elsewhere' => ['You want spin on your serve and drives', 'You’re on a tight budget'],
                'review' => "The Agassi Edge is the most forgiving way to get a soft touch at this price. Where the Graf’s raw face grips, the Agassi’s smoother carbon face lets the ball settle, and dinks and drops come off it slow and low.\n\nIt shares the Graf’s 16 mm core and 5.5\" handle, so it suits two-handed backhands too. It won’t give you much help on drives, and spin is only average, but for players who live at the kitchen line it’s an easy paddle to trust.",
                'who_uses' => 'Club doubles players around 2.5 to 3.2 who prefer to outlast opponents in dink rallies, and plenty of players who found the Graf a little too lively.',
                'prices' => ['JOOLA Australia' => [110.00, true, false], 'MyPickleball' => [110.00, true, false]],
            ],
            [
                'brand_name' => 'Obelisk', 'name' => 'Argyle', 'levels' => ['beginner', 'intermediate'], 'summary' => 'Grippy face and good spin for under $70',
                'intro' => 'A budget carbon hybrid with a textured face that spins better than its price suggests. A good first paddle for players who want to start working on topspin.',
                'weight_g' => 226, 'core_mm' => 16, 'core_type' => 'honeycomb', 'core_detail' => 'Polymer honeycomb', 'face' => 'carbon', 'face_detail' => 'Textured carbon',
                'shape' => 'hybrid', 'length_in' => 16.3, 'width_in' => 7.6, 'handle_in' => 5.25, 'grip_in' => 4.25, 'approvals' => 'USA Pickleball approved', 'usap_approved' => true,
                'cover_included' => false, 'rrp_cents' => 7995,
                'score_power' => 5, 'score_control' => 6.5, 'score_spin' => 8, 'score_hand_speed' => 6, 'score_forgiveness' => 6,
                'pros' => ['Spin for very little money', 'Comfortable grip', 'Hybrid reach'],
                'cons' => ['Feels a little hollow on hard drives', 'No cover'],
                'good_for' => ['You want spin but your budget is under $70', 'You’re learning to roll your forehand'],
                'look_elsewhere' => ['You want power from the back', 'You want the softest dink'],
                'review' => "For under $70 the Argyle has no business spinning the ball this well. The textured face grabs on serves and rolled drives, and the 16 mm core keeps it controllable at the net.\n\nIt isn’t perfect: hard drives feel a bit hollow and there’s no cover in the box. But as a first paddle for a player who wants to learn topspin, it’s great value.",
                'who_uses' => 'New players on a budget, and club players who want a cheap second paddle for the car.',
                'prices' => ['MyPickleball' => [67.96, true, false]],
            ],
            [
                'brand_name' => 'Head', 'name' => 'Radical Pro', 'levels' => ['beginner', 'intermediate'], 'summary' => 'Solid on drives and forgiving, feels like tennis',
                'intro' => 'A slightly head-heavy hybrid that feels familiar to tennis players: solid on drives, forgiving when you mistime one, and comfortable from the baseline.',
                'weight_g' => 232, 'core_mm' => 14, 'core_type' => 'honeycomb', 'core_detail' => 'Polymer honeycomb', 'face' => 'fibreglass', 'face_detail' => 'Fibreglass',
                'shape' => 'hybrid', 'length_in' => 16.0, 'width_in' => 7.8, 'handle_in' => 5.1, 'grip_in' => 4.25, 'approvals' => 'USA Pickleball approved', 'usap_approved' => true,
                'cover_included' => true, 'elbow_friendly' => false, 'rrp_cents' => 8995,
                'score_power' => 6, 'score_control' => 6, 'score_spin' => 5.5, 'score_hand_speed' => 6, 'score_forgiveness' => 7,
                'pros' => ['Solid, stable drives', 'Forgiving on mishits', 'Cover included'],
                'cons' => ['Less spin than carbon paddles', 'Heavier in fast exchanges'],
                'good_for' => ['You played tennis and like to hit through the ball', 'You stay back and drive a lot'],
                'look_elsewhere' => ['You want quick hands at the net', 'You want lots of spin'],
                'review' => "Head know what tennis players like, and the Radical Pro feels like a short racquet. The weight sits a little towards the head, so drives come through solid and stable, and the fibreglass face adds a bit of pop.\n\nThe cost is speed at the net and spin. In a fast hands battle it’s a touch slow, and the face doesn’t grab the ball like raw carbon. For a baseline player in their first year, though, it’s a dependable paddle.",
                'who_uses' => 'Former tennis players in their first year of pickleball, often playing at tennis clubs that have added pickleball lines.',
                'prices' => ['TennisGear' => [78.75, true, false], 'Tennis Warehouse' => [84.95, true, false]],
            ],

            // Made-up paddles for testing.
            [
                'brand_name' => 'Saltbush', 'name' => 'Drift', 'levels' => ['new', 'beginner'], 'summary' => 'Light, huge sweet spot, kind on the elbow',
                'intro' => 'A light fibreglass widebody with a thick core. Made for brand-new players and anyone with a sore elbow or wrist.',
                'weight_g' => 208, 'core_mm' => 16, 'core_type' => 'honeycomb', 'core_detail' => 'Polymer honeycomb', 'face' => 'fibreglass', 'face_detail' => 'Fibreglass',
                'shape' => 'widebody', 'length_in' => 15.8, 'width_in' => 8.0, 'handle_in' => 4.9, 'grip_in' => 4.125, 'swing_weight' => 102, 'approvals' => 'USA Pickleball approved',
                'usap_approved' => true, 'cover_included' => true, 'elbow_friendly' => true, 'rrp_cents' => 9900,
                'score_power' => 5.5, 'score_control' => 7, 'score_spin' => 5, 'score_hand_speed' => 7, 'score_forgiveness' => 8.5,
                'pros' => ['Biggest sweet spot we’ve scored', 'Very light', 'Easy on sore joints', 'Smaller 4 1/8" grip'],
                'cons' => ['Little spin', 'Not much put-away power'],
                'good_for' => ['You’re brand new to the game', 'Your elbow or wrist gets sore', 'You have smaller hands'],
                'look_elsewhere' => ['You want spin', 'You’re already rated 3.0 or above'],
                'review' => "The Drift is about as easy as a paddle gets. At 208 g it’s light in the hand, the widebody face is enormous, and the thick core takes the sting out of hard balls.\n\nThat makes it a great paddle for your first months, or for anyone coming back from an elbow or wrist injury. You’ll outgrow it once you start working on spin and put-aways, but by then it will have done its job.",
                'who_uses' => 'Brand-new players, older players returning to sport, and plenty of people managing tennis elbow.',
                'faqs' => [['question' => 'Is the Drift too light for a man?', 'answer' => 'Weight is about your arm, not who you are. If you like a heavier feel, add lead tape at three and nine o’clock.']],
                'prices' => ['MyPickleball' => [89.00, true, false], 'Tennis Warehouse' => [94.00, true, false]],
                'reviews' => [['new', 'months', 'TAS', 5, 'My physio suggested something lighter for my elbow. No pain since I switched to the Drift and I’m hitting more balls in.', 2]],
            ],
            [
                'brand_name' => 'Bluegum', 'name' => 'Wattle', 'levels' => ['new', 'beginner'], 'summary' => 'Cheap, cheerful first paddle',
                'intro' => 'A first paddle for under $60. Lively, light and good enough for social play while you decide if pickleball is for you.',
                'weight_g' => 212, 'core_mm' => 13, 'core_type' => 'honeycomb', 'core_detail' => 'Polymer honeycomb', 'face' => 'fibreglass', 'face_detail' => 'Fibreglass',
                'shape' => 'widebody', 'length_in' => 15.75, 'width_in' => 8.0, 'handle_in' => 5.0, 'grip_in' => 4.25, 'approvals' => 'USA Pickleball approved',
                'usap_approved' => true, 'cover_included' => false, 'rrp_cents' => 6995,
                'score_power' => 6, 'score_control' => 5.5, 'score_spin' => 4.5, 'score_hand_speed' => 7, 'score_forgiveness' => 7.5,
                'pros' => ['Under $60', 'Light and lively', 'Forgiving'],
                'cons' => ['Thin core makes dinks pop up', 'Basic grip'],
                'good_for' => ['You’re not sure you’ll stick with it', 'You want a spare for friends'],
                'look_elsewhere' => ['You play three or more times a week', 'You want soft touch'],
                'review' => "The Wattle does what a first paddle should: it’s cheap, it’s light, and it forgives a lot. The 13 mm core gives it plenty of pop, which helps new players get the ball over the net.\n\nThat same pop works against you at the kitchen, where dinks tend to sit up. Play for a few months, and when that starts to annoy you, it’s time for a 16 mm paddle.",
                'who_uses' => 'People in their first few weeks, and clubs buying a set of loan paddles for come-and-try days.',
                'prices' => ['Tennis Warehouse' => [59.95, true, true], 'MyPickleball' => [64.95, true, false]],
            ],
            [
                'brand_name' => 'Ironbark', 'name' => 'Sprout', 'levels' => ['beginner', 'intermediate'], 'summary' => 'An all-rounder to grow into',
                'intro' => 'A carbon hybrid that’s easy to use as a beginner and still holds up once you reach 3.0.',
                'weight_g' => 220, 'core_mm' => 16, 'core_type' => 'honeycomb', 'core_detail' => 'Polymer honeycomb', 'face' => 'carbon', 'face_detail' => 'Carbon fibre',
                'shape' => 'hybrid', 'length_in' => 16.25, 'width_in' => 7.6, 'handle_in' => 5.25, 'grip_in' => 4.25, 'swing_weight' => 110, 'twist_weight' => 6.2,
                'approvals' => 'USA Pickleball approved', 'usap_approved' => true, 'cover_included' => true, 'rrp_cents' => 12900,
                'score_power' => 5.5, 'score_control' => 7, 'score_spin' => 6.5, 'score_hand_speed' => 6, 'score_forgiveness' => 7,
                'pros' => ['Balanced in every area', 'Cover included', 'Australian brand'],
                'cons' => ['Doesn’t stand out at anything'],
                'good_for' => ['You want one paddle for your first two years', 'You play a bit of everything'],
                'look_elsewhere' => ['You know exactly what you want more of'],
                'review' => "The Sprout is the definition of an all-rounder. Scores between 5.5 and 7 across the board mean there’s nothing you’ll have to work around, and nothing that will wow you either.\n\nFor a player who doesn’t yet know whether they’ll be a banger or a dinker, that’s exactly the point.",
                'who_uses' => 'Players in their first two years who want to buy once.',
                'prices' => ['MyPickleball' => [119.00, true, false], 'TennisGear' => [125.00, false, false]],
            ],
            [
                'brand_name' => 'Ironbark', 'name' => 'Splinter Lite', 'levels' => ['beginner', 'intermediate'], 'summary' => 'Fastest hands under $150',
                'intro' => 'A very light carbon hybrid for players who win points in fast exchanges at the net.',
                'weight_g' => 204, 'core_mm' => 14, 'core_type' => 'honeycomb', 'core_detail' => 'Polymer honeycomb', 'face' => 'carbon', 'face_detail' => 'Carbon fibre',
                'shape' => 'hybrid', 'length_in' => 16.25, 'width_in' => 7.5, 'handle_in' => 5.25, 'grip_in' => 4.125, 'swing_weight' => 98,
                'approvals' => 'USA Pickleball approved', 'usap_approved' => true, 'cover_included' => true, 'elbow_friendly' => true, 'rrp_cents' => 14900,
                'score_power' => 5, 'score_control' => 6.5, 'score_spin' => 6.5, 'score_hand_speed' => 8.5, 'score_forgiveness' => 6,
                'pros' => ['Lightning in hand battles', 'Light on the arm', 'Small grip available'],
                'cons' => ['Can feel unstable on hard drives', 'Little free power'],
                'good_for' => ['You love the hands battle at the kitchen', 'You want something very light'],
                'look_elsewhere' => ['You drive a lot from the baseline'],
                'review' => "At 204 g with a swing weight under 100, the Splinter Lite is the quickest paddle we’ve scored in this price range. In a fast exchange at the net it feels like it’s already there.\n\nThe flip side is stability: a hard drive into the edge can twist it in your hand, and you’ll supply all the power yourself.",
                'who_uses' => 'Doubles players who like to stand at the kitchen line and take the ball early.',
                'prices' => ['Tennis Warehouse' => [139.00, true, false]],
            ],
            [
                'brand_name' => 'Saltbush', 'name' => 'Tide Pro', 'levels' => ['intermediate', 'advanced'], 'summary' => 'Control first, with a forgiving face',
                'intro' => 'A raw carbon widebody with a 16 mm core, built for intermediate players who win with resets, drops and patience.',
                'weight_g' => 225, 'core_mm' => 16, 'core_type' => 'honeycomb', 'core_detail' => 'Polymer honeycomb', 'face' => 'raw_carbon', 'face_detail' => 'Raw T700 carbon',
                'shape' => 'widebody', 'length_in' => 16.0, 'width_in' => 7.9, 'handle_in' => 5.25, 'grip_in' => 4.25, 'swing_weight' => 112, 'twist_weight' => 6.8,
                'approvals' => 'USAP, UPA-A', 'usap_approved' => true, 'cover_included' => true, 'rrp_cents' => 18900,
                'score_power' => 5.5, 'score_control' => 8.5, 'score_spin' => 7, 'score_hand_speed' => 7, 'score_forgiveness' => 7.5,
                'pros' => ['Best control under $200', 'Stable on blocks', 'Big sweet spot'],
                'cons' => ['Not much put-away power'],
                'good_for' => ['You’re 3.0 to 4.0 and win with soft game', 'You want resets that land'],
                'look_elsewhere' => ['You want to end points with drives'],
                'review' => "The Tide Pro is a control paddle through and through. Resets from the middle of the court drop like they’re meant to, and the widebody face keeps blocks stable even when you’re late.\n\nIt asks you to finish points with placement rather than pace.",
                'who_uses' => 'Intermediate doubles players who have learnt the soft game and want a paddle that rewards it.',
                'prices' => ['MyPickleball' => [169.00, true, true], 'Tennis Warehouse' => [189.00, true, false]],
            ],
            [
                'brand_name' => 'Southerly', 'name' => 'Breeze', 'levels' => ['intermediate', 'advanced'], 'summary' => 'A true all-court paddle',
                'intro' => 'A foam-core raw carbon hybrid that gives you power when you swing and softness when you don’t.',
                'weight_g' => 228, 'core_mm' => 16, 'core_type' => 'honeycomb_foam', 'core_detail' => 'Honeycomb with foam-injected edges', 'face' => 'raw_carbon', 'face_detail' => 'Raw T700 carbon',
                'shape' => 'hybrid', 'length_in' => 16.5, 'width_in' => 7.5, 'handle_in' => 5.5, 'grip_in' => 4.25, 'swing_weight' => 114, 'twist_weight' => 6.6,
                'approvals' => 'USAP, UPA-A', 'usap_approved' => true, 'cover_included' => true, 'rrp_cents' => 21900,
                'score_power' => 7, 'score_control' => 7.5, 'score_spin' => 7.5, 'score_hand_speed' => 6.5, 'score_forgiveness' => 6.5,
                'pros' => ['Power and touch in one paddle', 'Long handle', 'Great spin'],
                'cons' => ['Pricey', 'Takes time to get used to'],
                'good_for' => ['You play all-court', 'You use two hands on the backhand'],
                'look_elsewhere' => ['You’re still learning the basics'],
                'review' => "The Breeze is the most balanced paddle we’ve scored. The foam-injected edges add stability and pop, while the 16 mm core keeps the dink soft.\n\nIt rewards a full swing and a soft hand in equal measure, which makes it a great step up for an all-court player.",
                'who_uses' => 'Players around 3.5 to 4.2 who play tournaments as well as social sessions.',
                'prices' => ['TennisGear' => [189.00, true, true], 'MyPickleball' => [209.00, true, false]],
            ],
            [
                'brand_name' => 'Ironbark', 'name' => 'Heartwood 14', 'levels' => ['intermediate', 'advanced'], 'summary' => 'Power and spin from the baseline',
                'intro' => 'An elongated raw carbon paddle with a thin core, for players who like to drive and finish points.',
                'weight_g' => 235, 'core_mm' => 14, 'core_type' => 'honeycomb_foam', 'core_detail' => 'Honeycomb with foam edges', 'face' => 'raw_carbon', 'face_detail' => 'Raw T700 carbon, thermoformed',
                'shape' => 'elongated', 'length_in' => 16.5, 'width_in' => 7.4, 'handle_in' => 5.5, 'grip_in' => 4.25, 'swing_weight' => 118, 'twist_weight' => 6.3,
                'approvals' => 'USAP, UPA-A', 'usap_approved' => true, 'cover_included' => true, 'rrp_cents' => 24900,
                'score_power' => 8.5, 'score_control' => 6, 'score_spin' => 8.5, 'score_hand_speed' => 5.5, 'score_forgiveness' => 5,
                'pros' => ['Big power', 'Top-class spin', 'Reach for singles'],
                'cons' => ['Small sweet spot', 'Dinks need care'],
                'good_for' => ['You drive and attack', 'You play singles'],
                'look_elsewhere' => ['You win with touch', 'You mishit a lot'],
                'review' => "The Heartwood 14 is a weapon from the back of the court. The thermoformed raw carbon face and thin core send drives through fast and heavy with topspin.\n\nIt’s less friendly at the kitchen: dinks need a soft hand, and the sweet spot is narrow.",
                'who_uses' => 'Aggressive players around 3.5 and up, and singles specialists.',
                'prices' => ['MyPickleball' => [239.00, true, false], 'TennisGear' => [249.00, true, false]],
                'reviews' => [['advanced', 'months', 'VIC', 5, 'Drives are heavy and dip hard. Took a few weeks to tame the dinks but my win rate in mixed has gone up.', 1]],
            ],
            [
                'brand_name' => 'Southerly', 'name' => 'Gale', 'levels' => ['advanced', 'open'], 'summary' => 'Maximum power for advanced players',
                'intro' => 'A heavy elongated thermoformed paddle with a 13 mm core. All-out power for advanced and open players.',
                'weight_g' => 240, 'core_mm' => 13, 'core_type' => 'honeycomb_foam', 'core_detail' => 'Honeycomb with foam edges', 'face' => 'raw_carbon', 'face_detail' => 'Raw T700 carbon, thermoformed',
                'shape' => 'elongated', 'length_in' => 16.5, 'width_in' => 7.3, 'handle_in' => 5.75, 'grip_in' => 4.375, 'swing_weight' => 124, 'twist_weight' => 6.0,
                'approvals' => 'USAP, UPA-A', 'usap_approved' => true, 'cover_included' => true, 'rrp_cents' => 31900,
                'score_power' => 9, 'score_control' => 5.5, 'score_spin' => 8, 'score_hand_speed' => 5, 'score_forgiveness' => 4.5,
                'pros' => ['The most power we’ve scored', 'Long handle', 'Great spin'],
                'cons' => ['Demanding to control', 'Heavy in fast exchanges'],
                'good_for' => ['You’re 4.0+ and want to end points', 'You play singles'],
                'look_elsewhere' => ['You’re not yet 3.5', 'You have elbow trouble'],
                'review' => "The Gale is built for one thing: hitting through people. A 13 mm core, foam edges and a heavy swing weight make drives and overheads come off with real pace.\n\nThat power comes at a cost in control, and it’s unforgiving off-centre. In the right hands, it’s a match-winner.",
                'who_uses' => 'Advanced and open tournament players.',
                'prices' => ['MyPickleball' => [299.00, true, false], 'Tennis Warehouse' => [319.00, true, false]],
            ],
            [
                'brand_name' => 'Bluegum', 'name' => 'Ghost Gum', 'levels' => ['advanced', 'open'], 'summary' => 'Premium full-foam control and spin',
                'intro' => 'A premium full-foam paddle with outstanding spin and touch, for advanced players who want the best feel money can buy.',
                'weight_g' => 232, 'core_mm' => 16, 'core_type' => 'foam', 'core_detail' => 'Full foam core', 'face' => 'raw_carbon', 'face_detail' => 'Raw Toray T700 carbon',
                'shape' => 'hybrid', 'length_in' => 16.5, 'width_in' => 7.5, 'handle_in' => 5.5, 'grip_in' => 4.25, 'swing_weight' => 116, 'twist_weight' => 6.9,
                'approvals' => 'USAP, UPA-A', 'usap_approved' => true, 'cover_included' => true, 'rrp_cents' => 39900,
                'score_power' => 7.5, 'score_control' => 8.5, 'score_spin' => 9, 'score_hand_speed' => 6, 'score_forgiveness' => 7,
                'pros' => ['Best spin we’ve scored', 'Soft, consistent feel', 'Australian brand'],
                'cons' => ['Very expensive'],
                'good_for' => ['You’re advanced and want the best feel', 'You play tournaments'],
                'look_elsewhere' => ['You’re on any kind of budget'],
                'review' => "The Ghost Gum’s full-foam core gives a feel that honeycomb paddles can’t match: consistent across the face, soft on dinks and lively when you swing.\n\nCombined with a raw Toray face, it’s the most complete paddle in our list, at a price to match.",
                'who_uses' => 'Advanced and open players who play tournaments regularly.',
                'prices' => ['MyPickleball' => [379.00, true, false]],
            ],
        ];
    }
}
