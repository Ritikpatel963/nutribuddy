<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ProductReviewsSeeder extends Seeder
{
    public const MIN_PER_PRODUCT = 117;

    public const MAX_PER_PRODUCT = 174;

    public function run(): void
    {
        $products = Product::query()->orderBy('id')->get(['id', 'name', 'slug', 'is_combo']);
        if ($products->isEmpty()) {
            return;
        }

        $reviewerIds = $this->ensureReviewerPool();
        $now = Carbon::now();
        $assignedTargets = [];

        foreach ($products as $product) {
            $targetCount = $this->targetCountForProduct($product, $assignedTargets);
            $assignedTargets[] = $targetCount;

            $existingActive = ProductReview::query()
                ->where('product_id', $product->id)
                ->where('is_active', true)
                ->count();

            if ($existingActive > $targetCount) {
                $excess = $existingActive - $targetCount;
                $seededExcessIds = ProductReview::query()
                    ->where('product_id', $product->id)
                    ->where('is_active', true)
                    ->whereIn('user_id', $reviewerIds)
                    ->orderByDesc('id')
                    ->limit($excess)
                    ->pluck('id');

                if ($seededExcessIds->isNotEmpty()) {
                    ProductReview::query()->whereIn('id', $seededExcessIds)->delete();
                }

                Cache::forget('testimonials:summary:v1:'.$product->id);

                continue;
            }

            $needed = max(0, $targetCount - $existingActive);
            if ($needed === 0) {
                Cache::forget('testimonials:summary:v1:'.$product->id);

                continue;
            }

            $usedUserIds = ProductReview::query()
                ->where('product_id', $product->id)
                ->pluck('user_id')
                ->filter()
                ->all();

            $availableUsers = array_values(array_diff($reviewerIds, $usedUserIds));
            $seed = crc32('nb_reviews_v2_'.($product->slug ?: $product->id));
            $reviews = $this->buildProductReviews(
                product: $product,
                count: $needed,
                availableUserIds: $availableUsers,
                fallbackUserIds: $reviewerIds,
                seed: $seed,
                now: $now
            );

            foreach (array_chunk($reviews, 50) as $chunk) {
                DB::table('product_reviews')->insert($chunk);
            }

            Cache::forget('testimonials:summary:v1:'.$product->id);
        }

        Cache::forget('testimonials:summary:v1:all');
    }

    /**
     * Pick a deterministic, uneven review count per product so totals look organic across the catalog.
     *
     * @param  list<int>  $assignedTargets
     */
    private function targetCountForProduct(Product $product, array $assignedTargets): int
    {
        $span = self::MAX_PER_PRODUCT - self::MIN_PER_PRODUCT + 1;
        $hash = abs(crc32('nb_uneven_reviews_'.($product->slug ?: $product->name ?: $product->id)));
        $target = self::MIN_PER_PRODUCT + ($hash % $span);

        while ($target % 5 === 0 || in_array($target, $assignedTargets, true)) {
            $target++;
            if ($target > self::MAX_PER_PRODUCT) {
                $target = self::MIN_PER_PRODUCT;
            }
        }

        return $target;
    }

    /** @return list<int> */
    private function ensureReviewerPool(): array
    {
        $names = $this->indianParentNames();
        $emails = [];
        foreach ($names as $index => $name) {
            $emails[$index] = sprintf('parent%03d@review.nutribuddy.local', $index + 1);
        }

        $existing = User::query()
            ->whereIn('email', $emails)
            ->pluck('id', 'email')
            ->all();

        $missingRows = [];
        $hashedPassword = null;
        $now = Carbon::now();

        foreach ($names as $index => $name) {
            $email = $emails[$index];
            if (isset($existing[$email])) {
                continue;
            }

            $hashedPassword ??= Hash::make('ReviewParent#2026');
            $createdAt = $now->copy()->subDays(180 + ($index % 90))->subMinutes(($index * 37) % 1440);

            $missingRows[] = [
                'name' => $name,
                'email' => $email,
                'email_verified_at' => $createdAt,
                'phone' => null,
                'password' => $hashedPassword,
                'role' => 'customer',
                'is_active' => true,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];
        }

        if ($missingRows !== []) {
            DB::table('users')->insert($missingRows);
            $existing = User::query()
                ->whereIn('email', $emails)
                ->pluck('id', 'email')
                ->all();
        }

        $ids = [];
        foreach ($emails as $email) {
            if (isset($existing[$email])) {
                $ids[] = (int) $existing[$email];
            }
        }

        return $ids;
    }

    /**
     * @param  list<int>  $availableUserIds
     * @param  list<int>  $fallbackUserIds
     * @return list<array<string, mixed>>
     */
    private function buildProductReviews(
        Product $product,
        int $count,
        array $availableUserIds,
        array $fallbackUserIds,
        int $seed,
        Carbon $now
    ): array {
        $theme = $this->detectTheme($product);
        $pool = $this->commentPools($theme);

        // Deterministic shuffle per product so every product has a distinct review order
        $fiveStar = $this->deterministicShuffle($pool['five'], $seed + 11);
        $fourStar = $this->deterministicShuffle($pool['four'], $seed + 23);
        $threeStar = $this->deterministicShuffle($pool['three'], $seed + 37);
        $longFive = $this->deterministicShuffle($pool['long_five'], $seed + 41);
        $longFour = $this->deterministicShuffle($pool['long_four'], $seed + 43);
        $longThree = $this->deterministicShuffle($pool['long_three'], $seed + 47);

        $users = $this->deterministicShuffle(
            count($availableUserIds) >= $count ? $availableUserIds : $fallbackUserIds,
            $seed + 53
        );

        // Natural parent rating mix: ~72% 5-star, ~20% 4-star, ~8% 3-star
        $ratingsPlan = [];
        for ($i = 0; $i < $count; $i++) {
            $slot = $i % 25;
            if ($slot < 18) {
                $ratingsPlan[] = 5;
            } elseif ($slot < 23) {
                $ratingsPlan[] = 4;
            } else {
                $ratingsPlan[] = 3;
            }
        }
        $ratingsPlan = $this->deterministicShuffle($ratingsPlan, $seed + 71);

        $fiveIdx = 0;
        $fourIdx = 0;
        $threeIdx = 0;
        $longFiveIdx = 0;
        $longFourIdx = 0;
        $longThreeIdx = 0;
        $rows = [];

        for ($i = 0; $i < $count; $i++) {
            $rating = $ratingsPlan[$i];
            $useLong = ($i % 5 === 1);

            if ($rating === 5) {
                if ($useLong && $longFiveIdx < count($longFive)) {
                    $comment = $longFive[$longFiveIdx++];
                } else {
                    $comment = $fiveStar[$fiveIdx % count($fiveStar)];
                    $fiveIdx++;
                }
            } elseif ($rating === 4) {
                if ($useLong && $longFourIdx < count($longFour)) {
                    $comment = $longFour[$longFourIdx++];
                } else {
                    $comment = $fourStar[$fourIdx % count($fourStar)];
                    $fourIdx++;
                }
            } else {
                if ($useLong && $longThreeIdx < count($longThree)) {
                    $comment = $longThree[$longThreeIdx++];
                } else {
                    $comment = $threeStar[$threeIdx % count($threeStar)];
                    $threeIdx++;
                }
            }

            $userId = $users[$i % count($users)];
            // Spread naturally over last ~160 days with recent reviews included
            $daysAgo = (int) floor(($i / max(1, $count)) * 155) + (($seed + $i * 3) % 5);
            $createdAt = $now->copy()
                ->subDays($daysAgo)
                ->subHours(($seed + $i * 7) % 24)
                ->subMinutes(($seed + $i * 13) % 60);

            $rows[] = [
                'product_id' => $product->id,
                'user_id' => $userId,
                'rating' => $rating,
                'comment' => $comment,
                'is_active' => true,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];
        }

        return $rows;
    }

    private function detectTheme(Product $product): string
    {
        $haystack = strtolower($product->name.' '.$product->slug);

        return match (true) {
            str_contains($haystack, 'brahmi'), str_contains($haystack, 'brain'), str_contains($haystack, 'dha') => 'brain',
            str_contains($haystack, 'kadha') => 'kadha',
            str_contains($haystack, 'sibling') => 'sibling',
            str_contains($haystack, 'exam') => 'exam',
            str_contains($haystack, 'winter') => 'winter',
            str_contains($haystack, 'immunity'), str_contains($haystack, 'multivitamin') => 'immunity',
            default => 'combo',
        };
    }

    /**
     * Deterministic Fisher-Yates shuffle that avoids mutating global mt_srand state cleanly.
     *
     * @template T
     *
     * @param  array<int, T>  $items
     * @return list<T>
     */
    private function deterministicShuffle(array $items, int $seed): array
    {
        $list = array_values($items);
        $n = count($list);
        $state = $seed & 0x7FFFFFFF;
        if ($state === 0) {
            $state = 1234567;
        }

        for ($i = $n - 1; $i > 0; $i--) {
            $state = ($state * 1103515245 + 12345) & 0x7FFFFFFF;
            $j = $state % ($i + 1);
            [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
        }

        return $list;
    }

    /**
     * Authentic, short, medium & detailed Indian parent & guardian comments grouped by theme & star rating.
     *
     * @return array{five: list<string>, four: list<string>, three: list<string>, long_five: list<string>, long_four: list<string>, long_three: list<string>}
     */
    private function commentPools(string $theme): array
    {
        $sharedFive = [
            'kids love the taste',
            'good product my son takes it daily',
            'Fast delivery and neat packaging',
            'ordered 2nd bottle good so far',
            'No fuss while giving to kids thats the best part',
            'my daughter reminds me every morning to give her gummy',
            'clean ingredients, doesnt taste medicinal at all',
            'Bought for my 6 yr old nephew he likes it alot',
            'Seal was intact and delivery came in 3 days',
            'nice taste not overly sugary like candy',
            'My mother in law checks every label and even she approved it',
            'happy with quality will order again',
            'Both my grandchildren take it after breakfast',
            'delivery was quick to Pune, bottle looks sturdy',
            'Didnt expect my picky eater to like it but she finished half bottle already',
            'good value when bought with coupon',
            'no artificial aftertaste... kids eat easily',
            'Using from past 2 months, pretty satisfied',
            'tastes good and easy to chew',
            'Received fresh batch with good expiry date',
            'My 8yo boy asks for it after dinner daily',
            'Very convenient for school morning rush',
            'tried 2 other brands earlier, kid spat them out.. this one he eats',
            'recommended by my sister for her kids so tried it, good experience',
            'gud quality. packaging was proper',
            'Kids dont need reminding, actually look forward to it',
            'mild flavor, easy for smaller kids to chew properly',
            'Third order now. Consistent taste across batches',
            'my husband also tried one and said taste is actually nice lol',
            'Delivered before time in Jaipur. Fresh stock',
            'finally something healthy without fighting at breakfast table',
            'nice product ty',
            'great taste and no upset stomach',
            'ordered for my twin girls, both enjoy it',
            'Packaging is child safe cap which is really useful at home',
            'very happy... my son takes it willingly before school bus',
            'good experience overall',
            'Worth it for fussy eaters who skip fruits',
            'fresh mfg date recieved. happy mom',
            'bought for my niece birthday gift along with toys she loved it',
            'gave it to my 6yo after tiffin.. zero drama',
            'tried on neighbor parent suggestion, worked really well',
            'packaging box was neat, bottle looks genuine',
            'no bitter smell even when jar opens',
            'my son prefers this over every syrup we tried',
            'good shelf life recieved.. over 14 months left',
            'very smooth ordering, reached Ahmedabad in 3 days',
            'happy to stick with this brand for kids nutrition',
            'my younger daughter finishes hers in seconds lol',
            'finally found veg option kids actually enjoy eating',
            'zero tummy discomfort even on light breakfast days',
            'parents in our building society recommended this',
            'good consistency and pleasant aroma',
            'my son takes it daily without skipping',
            'clean taste, doesnt feel coated in cheap sugar',
            'reached safely in Lucknow.. seal tightly packed',
            'grandpa hands it over every evening after study time',
            'no messy spoons or stains on uniform',
            'really convenient for morning rush before 7am bus',
            'kids think its a treat which makes my job easy haha',
            'good batch recieved, soft to chew',
            'ordered for cousins kids too during Diwali visit',
            'husband reads every nutrition label and gave green signal',
            'taste is mild and fruity not overpowering',
            'worked steadily over 2 months of regular use',
            'definitely repeating before current jar finishes',
            'worth buying during combo sale deals',
            'zero complaints from fussy 5 year old',
            'nice safe cap design away from tiny toddler hands',
            'delivered on time in Nagpur, fresh stock',
            'consistent texture and flavor on reorder',
            'simple daily nutrition habit at home',
            'kid happily takes it right after evening milk',
        ];

        $sharedFour = [
            'Good taste delivery took 5 days to Lucknow',
            'Kids like it.. price feels slightly high without offer',
            'quality is gud just wish bottle quantity was little more',
            'my son likes it, daughter finds it ok ok',
            'Outer box was slightly dented bt inside jar seal was completely safe',
            'Taste is nice let see after completing 2 months',
            'good product only thing delivery partner called twice for address',
            'eats without tantrum which is a big relief. 4 stars for price',
            'pretty decent.. slightly chewy at first bt kid got used to it',
            'nice taste, using since 3 weeks now',
            'good overall would prefer larger pack option',
            'Delivered in 4 days. Kids happy',
            'quality looks genuine, expiry is far off',
            'not too sweet which is good.. 4 star bcz delivery got delayed by a day',
            'my nephew likes it, takes daily after lunch',
            'decent product, ordered during sale',
            'good for daily routine, cap is tight to open which is safe for toddlers',
            'realy nice taste compared to syrups',
            'good texture, wish COD fee wasnt extra',
            'kid takes it cleanly most days, skips only occasionally',
            'nice packaging, reached Jaipur in 4 days',
            'taste is good bt my elder child eats faster than younger',
            'quality solid, bottle finishes quickly with two kids',
            'decent product, repeat order when coupon active',
            'no upset stomach, flavor decent',
            'courier tracking updated late bt parcel reached intact',
        ];

        $sharedThree = [
            'Taste is okayish my younger one liked it older one didnt finish',
            'Product is gud bt delivery took almost 7 days',
            'few gummies were slightly stuck to each other maybe bcz of summer heat',
            'quantity feels less if two kids share one bottle',
            'price thoda high lgta hai without coupon',
            'ok product... kid takes it on and off not everyday',
            'taste is a bit mild for my son, he prefers sweeter flavor',
            'bottle is small for the price, quality is fine though',
            'avg packaging, product itself seems ok',
            'took 6 days to reach Kochi.. otherwise fine',
            'taste is alright bt wish bigger value pack was default',
            'ok ok experience, courier delayed twice before delivery',
            'my 4yo took 2-3 days to adjust to chew texture',
            'packaging box arrived bent from corner though seal was intact',
            'decent ingredients bt felt slightly pricey for 30 day pack',
        ];

        $specific = match ($theme) {
            'brain' => [
                'five' => [
                    'bought for my 7 year old daughter she remembers poems better now',
                    'with brahmi i thought it will taste bitter bt zero bitterness',
                    'my son sits better during homework time since last month',
                    'happy to find dha + brahmi without fish smell!!',
                    'Kids hate fish oil syrups so these brain gummies saved us',
                    'teacher mentioned better attention in class recently.. could be this + routine',
                    'good for school going kids. my 9yo takes 1 daily',
                    'No fishy burps like other omega supplements, total relief',
                    'ordered 3rd jar for my son before his half yearly exams',
                    'brahmi + dha in gummy form is super smart idea for Indian parents',
                    'my 5 yr old doesnt eat almonds or walnuts at all so giving this',
                    'taste is yummy and light.. zero herbal smell',
                    'dadima checks everything we give kids and liked the brahmi ingredient',
                    'Using for 6 weeks now, morning sluggishness seems lower',
                    'great alternative to brain tonic syrups which always spill',
                    'my twin boys fight over the last gummy every month lol',
                    'focus during drawing and tuition has improved nicely',
                    'didnt think vegetarian dha gummy would taste this decent',
                    'Very gentle on stomach. My daughter takes it empty stomach sometimes no issue',
                    'Ordered after reading label carefully no sketchy sugar syrup overload',
                    'grandson loves these, calls them study candy haha',
                    'helped reduce screen fatigue crankiness in evening a bit',
                    'My 10 year old takes it along with milk in the morning',
                    'good taste my picky boy wont touch walnuts so this works',
                    'no chalky feel at all',
                    'Second purchase. Son genuinely enjoys the flavour',
                    'nice chewable texture, easy for 5 year old',
                    'bought for my younger brother in 4th std, likes it alot',
                    'clean brain nutrition without bribing the kid',
                    'fast delivery to Bangalore, my son started taking from day 1',
                    'teacher said he is more attentive in math period this term',
                    'zero artificial color taste.. soft chew',
                    'my daughter used to refuse almonds every morning.. this is way easier',
                    'good qty for 1 child for full month',
                    'loving the fact that its veg dha',
                    'my 8yo girl asks for her brain gummy before leaving for school',
                    'really helpful for kids who avoid nuts and seeds',
                    'tastes nice even adults feel like having one',
                    'good product, consistent quality on repeat order',
                    'started last month, kid is more active in morning classes',
                    'happy with the ingredients list, no unnecessary junk',
                    'best part no fishy aftertaste on fingers or mouth',
                    'got it for my grandson who hates milk mix powders',
                    'he takes it right after tiffin prep without any reminder',
                    'my kids pediatrician didnt have any issue with ingredients so continuing',
                    'soft gummies, doesnt stick in teeth',
                    'very good option for kids 6 to 11 age group',
                    'received fresh stock, kids already finished 1st week',
                    'simple daily habit now.. works smoothly',
                    'bought on friend recommendation.. happy so far',
                    'my son takes one after lunch every single day',
                    'actually saw steady focus during spelling practice',
                    'nice bottle easy to travel with when visiting grandparents',
                    'no messy spoon measuring like liquid tonics',
                    'daughter takes it happily, even reminded her cousin to try',
                    'flavor is pleasant.. not overpowering',
                    'continuing 4th bottle now for both my kids',
                    'good balance of taste and nutrition',
                    'my boy refuses badam milk everyday so this is our fix',
                    'neatly packed and fresh batch delivered',
                    'kid takes it without water or complaints',
                    'glad to see brahmi included without kadwa taste',
                    'ordered 2 bottles together, reached safely in Hyderabad',
                    'my 6 yr old enjoys the chew.. doesnt spit out',
                    'noticeable difference in evening reading focus after 5-6 weeks',
                    'clean label and kid friendly flavour',
                    'easy for my aged parents to give to my kid when im at office',
                    'good consistency, not rubbery',
                    'happy to repeat purchase next month too',
                    'worth trying if ur kid avoids dry fruits',
                ],
                'four' => [
                    'good taste, still waiting to see long term focus change as only 2 weeks done',
                    'son likes the flavour.. wish sugar was slightly less mentioned or 60 gummies pack',
                    'brahmi taste is hidden well, delivery took 4 days',
                    'nice option vs syrups, bit pricey per month',
                    'daughter likes it, hoping concentration improves over next 2 months',
                    'veg dha is huge plus.. 4 stars bcz box got crushed in transit',
                    'takes it happily every day, lets see exam performance next month',
                    'texture is good, a little chewy when kept in fridge',
                    'good product, wish subscription discount was clearer at checkout',
                    'kids like it, will update after finishing full bottle',
                    'no fishy smell which is awesome.. delivery was slightly late',
                    'my 8yo likes it more than multivitamin one',
                    'overall good daily supplement, bottle finishes fast',
                    'decent price during offer days',
                    'my son eats it daily, no stomach issues at all',
                    'easy to carry during travel.. 4 stars',
                    'my daughter enjoys it, wish it came in refill pouch too',
                    'good alternative to syrup bottles',
                ],
                'three' => [
                    'taste is alright, my 9yo finds flavor slightly mild',
                    'too early to tell memory results after 10 days',
                    'bit expensive if buying every month without discount',
                    'few pieces stuck near bottom of bottle',
                    'son eats it ok ok, prefers fruity sweet taste more',
                    'courier took 6 days, jar itself is alright',
                ],
            ],
            'immunity' => [
                'five' => [
                    'monsoon cough used to hit every 3 weeks.. this season went much better',
                    'fussy eater daughter refuses fruits so this covers basics well',
                    'my 5 yr old asks for multivitamin gummy first thing after brush',
                    'good immunity support for school going kids',
                    'finally stopped buying chalky vitamin tablets that kids throw away',
                    'my son used to fall sick right before unit tests.. much better past 2 months',
                    'tastes nice no weird vitamin B smell at all',
                    'great for kids who eat only dal rice and refuse green veggies',
                    'ordered 3rd time.. energy levels in evening play improved',
                    'kids daycare infections were nonstop, seeing steadier months now',
                    'grandmother gives one daily after lunch, kids love it',
                    'no synthetic syrup mess.. clean multivitamin',
                    'helpful during weather change time in Delhi',
                    'my picky 7yo eats zero salad atleast vitamins are sorted',
                    'good ingredient profile compared to local chemist gummies',
                    'gentle on tummy, never caused constipation or acidity',
                    'both my nephew and niece take these regularly',
                    'taste acha hai bache khushi se khate hain',
                    'my daughter had low appetite after fever.. slowly getting active again',
                    'worth it for monsoon and school opening months',
                    'fresh bottle received, soft gummies not hard',
                    'kids used to catch cold from school bus.. noticeable improvement',
                    'easy daily nutrition without chasing child with spoon',
                    'my 9yo plays cricket in evening and stays energetic',
                    'ordered on pediatrician cousin suggestion.. very good',
                    'not overly coated in granular sugar like supermarket candy',
                    'seal packed well, zero melting even in April heat',
                    'happy parent.. less frequent clinic visits lately',
                    'tastes better than zinc drops by miles',
                    'my son refuses chyawanprash completely so using this instead',
                    '3 months continuous use and very happy with results',
                    'great for growing kids who skip breakfast sometimes',
                    'good multivitamin mix without heavy artificial colors',
                    'delivery super quick to Mumbai, ordered again',
                    'kids take it after school snack time happily',
                    'husband checked the vitamin chart and liked the balance',
                    'my 4.5 yr old chews it easily, soft texture',
                    'good value during combo or prepaid order',
                    'no bad smell when opening the jar',
                    'keeps kids active even during humid weather',
                    'my sister recommended after seeing her kids immunity improve',
                    'honestly biggest win is zero morning tantrums',
                    'using alongside regular home food, feeling confident',
                    'nice bottle size lasts full month for 1 kid',
                    'very convenient while travelling outstation',
                    'daughter loved the flavor right from day 1',
                    'never upset my boys sensitive stomach',
                    'ordered 4th bottle today.. part of routine now',
                    'good overall immunity booster for pre-teens too',
                    'kids finish school tiffin and take gummy as treat',
                    'worked well post viral recovery weakness',
                    'packaging neat and clean, child lock works well',
                    'helpful when kids hate fruits and spinach',
                    'tastewise 10/10 for small kids',
                    'reliable product for year round immunity',
                    'gave to my twin nephews they always ask for more lol',
                    'simple and stress free way to cover daily vitamins',
                    'no artificial medicine aftertaste on tongue',
                    'seeing better stamina during football coaching',
                    'my kid reminds me if i forget to give after dinner',
                    'best multivitamin gummy we tried so far',
                    'smooth chewing texture, safe for 6yr old',
                    'fresh batch with long shelf life',
                    'happy with quality, worth every rupee',
                    'keeps seasonal sniffles much milder now',
                    'ordered 2 jars together to avoid running out',
                    'kids love it no complaints at all',
                    'clean ingredients made me trust this brand',
                    'deliverd next day basically in NCR, great',
                    'overall satisfied mom',
                ],
                'four' => [
                    'good multivitamin gummy, delivery took 4 days to Chennai',
                    'kid loves taste.. wish bottle had 45 or 60 gummies option',
                    'nice daily support, bit expensive without coupon',
                    'good quality.. slightly chewy if kept near window',
                    'my son loves it, daughter takes only sometimes',
                    'packaging could have bubble wrap though jar was intact',
                    'taste is nice, just started 2 weeks ago so monitoring immunity',
                    'helpful for picky eaters, 4 stars for small pack count',
                    'delivered late by 2 days otherwise very good',
                    'not medicinal at all.. wish more flavors were available',
                    'good product, my 7yo takes it happily after breakfast',
                    'honestly convenient.. price thoda kam hota to best tha',
                    'my kid likes it alot, repeat purchase probably',
                    'overall decent multivitamin for kids',
                    'jar cap was little tight first time opening bt good safety feature',
                    'kids like flavor, let see through rainy season',
                    'good quality, fast customer care response when i had query',
                    'ordered in sale, worth that price',
                ],
                'three' => [
                    'taste is ok.. my son prefers tangy flavor over this',
                    'qty finishes quick when 2 kids take daily',
                    'gummies slightly sticky at bottom of jar in May heat',
                    'courier delayed delivery by 3 days in Surat',
                    'product okish, didnt notice big change in 15 days yet',
                    'slightly costly for regular monthly use',
                ],
            ],
            'kadha' => [
                'five' => [
                    'kids never drink homemade bitter kadha.. this one my son takes without crying!!',
                    'so much relief during dry cough and throat itchiness',
                    'honestly shocked my 6yo actually likes tasty kadha',
                    'used it all through Dec Jan foggy mornings before school bus',
                    'my dadi also tasted it and liked the tulsi ginger balance',
                    'way better than forcing spicy black pepper decoction on kids',
                    'helped soothe my daughters scratchy throat in 2 days',
                    'love that there is no harsh bitterness',
                    'must have in Indian home during season change',
                    'gives warm comfort without making kids run away from spoon',
                    'my nephew stays with us and refused regular syrups.. he took this easily',
                    'tulsi and giloy benefits without the drama',
                    'kept cold away during monsoon camp trip',
                    'ordered 2nd bottle for my parents and kids both take it',
                    'gentle sweet herbal taste, not artificial cough syrup vibe',
                    'even my stubborn 8 year old opens mouth willingly',
                    'worked nicely when AC cold started sneezing at night',
                    'no drowsiness like chemical cough syrups!! huge relief',
                    'easy to carry in handbag when travelling',
                    'husband and son both had it during throat irritation, worked well',
                    'taste kafi acha hai compared to normal ayurvedic kadha',
                    'didnt expect kids to enjoy herbal kadha bt here we are lol',
                    'perfect after ice cream or cold water throat tickle',
                    'my 5yo asks for warm kadha spoon before sleeping',
                    'natural ingredients give peace of mind vs strong syrups',
                    'delivered fast and bottle had zero leakage',
                    'saved us from midnight coughing bouts twice this month',
                    'seal was tightly packed, clean ayurvedic formulation',
                    'great for school winter mornings in north India',
                    'daughter takes it straight or in lukewarm water happily',
                    'nani loved the concept bcz regular kadha always wasted in sink',
                    'my twins take it whenever weather turns windy',
                    'mild honey spice taste kids actually enjoy',
                    'ordered third bottle before monsoon starts',
                    'doesnt leave burning throat feel like strong ginger mixes',
                    'quick relief for mild congestion and morning sneezing',
                    'even my picky 4yr old tolerated the taste easily',
                    'worth keeping one extra bottle in kitchen cabinet',
                    'zero drowsiness in school hours unlike usual syrups',
                    'packaging leaked zero drops in transit.. well cushioned',
                    'son took it after getting wet in rain, stayed fine',
                    'good herbal support without refined white sugar load',
                    'great taste... feels soothing on throat immediately',
                    'bought for my aged father and 7yr son both liked it',
                    'best kids kadha option on market right now',
                    'helped settle cough after swimming class',
                    'easy measuring and pouring, not overly thick',
                    'my sister asked link after visiting us and trying it',
                    'gentle enough for daily winter maintenance',
                    'kids dont spit it out thats all a mom wants',
                    'very clean taste of tulsi and mulethi',
                    'good shelf life recieved.. March batch',
                    'helped my boy recover faster after mild seasonal flu',
                    'tasteful blend, not too spicy for little tongues',
                    'ordered on friend advice during pollution days in Delhi, helped throat',
                    'reliable natural remedy for home first aid',
                    'daughter actually finishes full spoon without making faces',
                    'feels warm and comforting at bedtime',
                    'fast shipping to Chandigarh',
                    'very happy with packaging and taste',
                    'takes just 10 seconds to give before bed',
                    'zero stomach upset, gentle herbs',
                    'even aunt took some during sore throat and liked it',
                    'much easier than boiling 6 spices for 20 mins every evening',
                    'kids loved it, already recommended in school whatsapp group',
                    'clean herbal smell when you open cap',
                    'helps clear morning phlegm gently',
                    'happy to repeat purchase every winter',
                    'very practical product for Indian weather swings',
                    'good experience, timely delivery',
                ],
                'four' => [
                    'good taste, bottle finishes slightly fast when whole family uses it',
                    'helped mild throat cough.. wish spoon or measuring cap was included',
                    'kids liked taste! delivery took 5 days to Patna',
                    'soothing flavor, a bit thick to pour near the end',
                    'much easier than making kadha at home, slightly pricey',
                    'my elder son loved it younger one needed warm water mix',
                    'good herbal formula, cap gets sticky if not wiped after pouring',
                    'worked nicely for winter cough, box was a bit crushed',
                    'taste is sweet-herbal, kids ok with it in lukewarm water',
                    'helpful during cold season, 4 stars for small bottle size',
                    'gentle and non drowsy, took 3-4 days to show full comfort',
                    'good product, wish larger 500ml family bottle existed',
                    'nice tulsi flavor, delivery guy came late evening',
                    'decent alternative to bitter syrups',
                    'worked well for mild sneezing, still good to keep handy',
                    'packing tape was loose outside bt bottle inside was safe',
                    'my daughter likes it warm, good winter helper',
                    'overall good ayurvedic option for kids',
                ],
                'three' => [
                    'my 5yo felt mild spice tickle initially so had to mix in warm water',
                    'bottle cap gets sticky around thread after few uses',
                    'quantity feels a little small for family price',
                    'delivery took 6 days during cold season when we needed urgently',
                    'taste is alright bt my very fussy kid still prefers gummies over liquid',
                    'average packaging, product itself seems decent',
                ],
            ],
            'sibling' => [
                'five' => [
                    'life saver for 2 kids!! no more fighting over whose jar is whose',
                    'good saving compared to buying two single jars separately',
                    'ordered for my 6yo daughter and 9yo son both love it',
                    'finally a pack tailored for two children households',
                    'my twins finish this smoothly in a month',
                    'saves me placing orders every 2 weeks',
                    'both grandkids take it together after breakfast without drama',
                    'great combo value.. came neatly packed together',
                    'no jealousy between brother and sister over flavors lol',
                    'bought for my son and his cousin staying with us for summer holidays',
                    'delivery was quick, expiry dates on both jars are fresh',
                    'actually cheaper per gummy than buying solo packs',
                    'keeps morning routine fast with 2 school going kids',
                    'my boys 5 and 8 both enjoy the taste equally',
                    'smart pack for Indian families with 2 kids',
                    'good packaging box held both bottles tightly',
                    'second time buying Sibling Pack, super convenient',
                    'both picky eaters take it daily without complaints',
                    'love the bundle discount, saved decent amount with coupon',
                    'delivered in 3 days to Pune, fresh batch',
                    'elder sister reminds younger brother to take his daily piece',
                    'good quality consistent in both jars',
                    'happy mom of two.. one order sorts the whole month',
                    'no broken seals, outer sleeve looked nice too',
                    'my niece and nephew both loved it when i gifted',
                    'taste is mild and yummy so both age groups liked it',
                    'lasts full 30 days cleanly for 2 kids',
                    'very practical combo without useless fillers',
                    'fast shipping and fresh manufacturing month',
                    'less clutter in kitchen shelf with matching pack',
                    'even my husband appreciates the cost savings on this pack',
                    'kids happily share without arguing',
                    'ordered 3rd Sibling Pack today, total staple at home',
                    'both my daughters became less cranky in mornings',
                    'great taste across both items, zero stomach issue',
                    'worth every rupee for two schoolers',
                    'good packaging, child safety lids work well on both',
                    'didnt have to pay shipping twice or track separate deliveries',
                    'super helpful during back to school season',
                    'both kids wait for their post-dinner gummy together',
                    'nice combo pricing, clean labels',
                    'very convenient subscription/repeat candidate',
                    'fresh stock recieved in Ahmedabad',
                    'recommended to my bhabhi for her two boys too',
                    'no artificial dye flavor, safe for daily habit',
                    'elder son 10yo and younger 5yo both enjoy it',
                    'solid value pack for parents of two',
                    'arrived well packed zero damage',
                    'my mom manages giving it easily to both grandkids when im working',
                    'smooth chewing texture for both ages',
                    'happy with consistent taste and quick courier',
                    'definitely ordering Sibling Pack every month now',
                    'saved trips to pharmacy for kids vitamins',
                    'both kids active in sports and tuition, good daily support',
                    'great combo for siblings close in age',
                    'best budget option when buying for two children',
                    'no mess, quick 1 minute routine for both',
                    'taste passes both picky eaters test cleanly',
                    'super satisfied with product and delivery speed',
                    'loved the convenience of this sibling bundle',
                    'arrived before weekend, started immediately',
                    'nice sturdy jars, reuse them later too haha',
                    'good nutrition coverage for two busy kids',
                    'zero tantrums from either kid',
                    'great experience.. 5 stars',
                    'fresh batch, sealed nicely',
                    'kids ask for it themselves every morning',
                    'worth it for double trouble households lol',
                    'very good quality and sensible bundling',
                    'happy customer, will repeat',
                ],
                'four' => [
                    'good combo value, delivery took 5 days to reach Nagpur',
                    'elder kid loves it younger one eats slowly, still worth the combo',
                    'nice saving.. outer carton corner was slightly pressed',
                    'great for two kids, wish you could pick different flavors inside',
                    'product is gud just delivery partner delayed by 1 day',
                    'economical vs single jars, 4 stars for price without promo',
                    'both kids like it, let see long term benefits after 2 packs',
                    'fresh stock received.. wish 3-kid option also existed lol',
                    'good daily habit for siblings, jar caps are tight initially',
                    'nice packaging, reached intact',
                    'convenient bundle, ordered on sale',
                    'both boys take it happily, hoping immunity holds well',
                    'quality is reliable, courier updates came slightly late',
                    'saves monthly ordering effort, decent discount',
                    'good product overall for two kids',
                    'one jar finished slightly faster bcz elder takes 2 sometimes haha',
                    'tasty and practical pack',
                    'worth buying as bundle over single bottles',
                ],
                'three' => [
                    'elder daughter liked it bt younger son found flavor just okay',
                    'good value bt shipping took 6 days',
                    'one jar had few gummies sticking together slightly in heat',
                    'wish there was bigger discount on sibling pack',
                    'ok pack, kids take it alternate days rather than daily',
                    'box arrived little crushed outside though inner jars ok',
                ],
            ],
            'exam' => [
                'five' => [
                    'bought before my sons 6th std finals.. helped keep routine steady',
                    'zero drowsy ingredients, great for evening revision focus',
                    'my daughter gets nervous before math exams, taking this calmly helps routine',
                    'good brain and energy nutrition combo during heavy tuition days',
                    'son takes it right after breakfast before leaving for test day',
                    'no bitter herbal or fishy taste.. pre-teen boy actually takes it',
                    'helped reduce after-school tiredness during February revision',
                    'ordered Exam Ready pack for both board prep niece and 7yo son',
                    'keeps focus steady without caffeine or sugary energy drinks!!',
                    'glad to avoid heavy sugar chocolates during study hours',
                    'my 11 yr old feels less sluggish during long study afternoons',
                    'packaging neat, fresh manufacturing batch',
                    'grandmother gives it before morning study slot',
                    'bought 2nd Exam Ready combo for final term tests',
                    'great combo for school test months when kids skip proper meals',
                    'taste is pleasant so zero arguments during stressful exam weeks',
                    'my son refuses badam shake daily so this exam pack is great backup',
                    'helped keep immunity strong too so kid didnt fall sick mid-exams',
                    'super important not catching cold during finals.. this combo covers both',
                    'fast delivery right before unit test week started',
                    'teacher remarked better alertness in class',
                    'son says taste is nice, reminds himself after dinner',
                    'no stomach discomfort even during early exam morning rush',
                    'clean label made me feel safe giving during prep months',
                    'worked well for my 13yo nephew preparing for scholarship exam',
                    'good combo value compared to individual bottles',
                    'keeps energy calm and steady without jittery feeling',
                    'saved us from skipping nutrition when exam timetable gets hectic',
                    'received neatly packed in Hyderabad within 3 days',
                    'my daughter enjoyed the taste through her Olympiad prep',
                    'very sensible combination for brain + immunity during stress',
                    'no weird medicine taste at all',
                    'kids eat it happily as evening study break treat',
                    'dadima approved the brahmi + multivitamin combo',
                    'fresh batch with good expiry',
                    'second order for annual exams now',
                    'helps maintain daily micronutrient balance when kids lose appetite from exam stress',
                    'convenient and hassle free for busy working parents',
                    'boy takes it every day cleanly without reminders',
                    'great combo.. worth ordering 1 month ahead of finals',
                    'zero fish smell, vegetarian friendly',
                    'noticed calmer concentration during reading hour',
                    'fast courier, undamaged sealed jars',
                    'my niece loves it, even asked her mom to reorder',
                    'good price during offer, saved well',
                    'doesnt make kids sleepy at all during afternoon revision',
                    'really helpful pack for school term time',
                    'my picky 9yo takes both easily',
                    'nice packaging, clearly labeled dosage',
                    'overall great experience during annual exam month',
                    'kids didnt fall sick all February which is rare for us!',
                    'taste is kid friendly yet not sickly sweet',
                    'happy parent.. will keep using through next term',
                    'good quality consistent on both jars',
                    'ordered with coupon, great deal',
                    'practical nutrition when study schedule leaves little time',
                    'both my kids used it through term 2 happily',
                    'clean taste, soft chew',
                    'my son asks for it before morning bus',
                    'very satisfied with quality',
                    'easy way to support focus & stamina naturally',
                    'no complaints from kids at all',
                    'delivered cleanly to Kolkata',
                    'helped bridge picky eating during exam fever',
                    'great gift pack for school going nephew too',
                    'good results over 5 weeks of consistent intake',
                    'definitely buying again before half-yearlies',
                    'thumbs up from our home',
                    'trusted ingredients, kids like it',
                    'smooth ordering and quick dispatch',
                ],
                'four' => [
                    'good combo for exam time.. ordered a bit late so wish 1 day express shipping was there',
                    'kids like the taste, price slightly steep without discount',
                    'good routine support.. need to start 4-6 weeks before exams for best feel',
                    'received cleanly in 4 days, outer box slightly bent',
                    'son likes gummies, takes regularly during study breaks',
                    'nice brain + immunity pairing, wish bigger pack existed',
                    'good quality, let see full annual exam results',
                    'no stomach upset, mild flavor liked by pre-teen',
                    'decent value bundle during sale',
                    'helpful when kids skip fruits in test week',
                    'delivered on time, seals intact',
                    'overall nice support pack, 4 stars',
                    'tastes fine, kid takes without fuss',
                    'wish flavor variety was selectable inside pack',
                    'good quality and clean nutrition',
                    'easy daily routine during heavy homework days',
                    'happy so far, 3 weeks in',
                    'practical combo for parents',
                ],
                'three' => [
                    'taste is okay bt bought only 1 week before exams so couldnt judge impact fully',
                    'delivery took 6 days which cut into exam prep days',
                    'slightly costly for monthly repeat without offer',
                    'son liked one jar more than the other',
                    'gummies slightly warm/soft inside courier box during March heat',
                    'ok overall.. need more time to see visible focus difference',
                ],
            ],
            'winter' => [
                'five' => [
                    'best winter kit for school kids.. kadha + gummies sorted Dec Jan!',
                    'saved us from constant winter cold and sneezing fits',
                    'morning fog and 7am school bus used to mean weekly cough.. much better this winter',
                    'kids actually take this kadha without tears AND enjoy the gummies',
                    'must have pack in North India winters',
                    'both my grandchildren used this kit smoothly from Nov to Feb',
                    'smart combo combining immunity + throat comfort',
                    'delivery came super fast right when temperature dropped',
                    'zero drowsiness before morning classes',
                    'saved money ordering Winter Shield bundle vs single packs',
                    'kept my 6yo active even when whole class was catching flu',
                    'grandma approves the tulsi kadha + vitamin mix',
                    'taste is great on both products, zero bitterness',
                    'ordered 2nd Winter Shield kit in January',
                    'clean natural defense without rushing to chemist syrups every week',
                    'packaging was sturdy and bottle cap had zero leak',
                    'helpful when kids secretly drink cold water or eat ice cream in winter haha',
                    'my picky 8yo asks for the gummies and drinks warm kadha happily',
                    'great relief during chilly pollution mornings in Gurgaon',
                    'easy bedtime + morning routine for busy parents',
                    'recommended to two friends in society group and they loved it',
                    'lasted decently well through peak cold weeks',
                    'daughter recovered fast from mild sniffle and didnt miss annual day',
                    'love how kids dont treat it like medicine',
                    'received fresh stock, very clean labeling',
                    'my nephew hated regular kadha bt finished this combo smoothly',
                    'worth every rupee in winter months',
                    'warm soothing throat feel without harsh pepper burn',
                    'no upset tummy at all for my 5 year old',
                    'both immunity gummies and kadha complement each other nicely',
                    'fast shipping to Jaipur, started same evening',
                    'husband also takes spoon of kadha sometimes lol',
                    'good shelf life left even for next monsoon',
                    'kept kids energy up even on short dark winter days',
                    'finally peace of mind during school picnic in December',
                    'box arrived neat with proper cushioning around liquid bottle',
                    'best winter purchase we made for kids health',
                    'third order from NutriBuddy, consistently good standards',
                    'kids loved both flavor and easy routine',
                    'simple, practical, no unnecessary mess',
                    'worked well when AC/heater weather shift started cough',
                    'my daughter calls it her winter shield booster',
                    'great combo pricing during seasonal sale',
                    'honestly fewer missed school days this term',
                    'safe gentle formula even for younger kids 5+',
                    'no artificial cough syrup smell in the house',
                    'timely delivery, sealed fresh',
                    'happy with quality across both bottles',
                    'good for families with outdoor playing kids',
                    'nani keeps this ready every evening at 8pm',
                    'taste passed picky toddler and 9yo test both',
                    'reliable winter companion for Indian parents',
                    'smooth ordering experience, delivered in 3 days',
                    'my son asks for his kadha warm before blanket time',
                    'great bundle value with coupon applied',
                    'zero leakage or broken seal',
                    'noticed milder colds that cleared up fast',
                    'keeps immunity supported without forcing fruits on cold mornings',
                    'super helpful pack for Nov-Feb weather',
                    'kids happy, parents relaxed',
                    'very decent taste and clean ingredients',
                    'will definitely stock up again next October',
                    'ordered for my sister in Shimla, reached nicely packed',
                    'good experience overall',
                    'love that its kid friendly ayurveda + vitamins',
                    'solid 5 star winter kit',
                    'consistent taste till last spoon & gummy',
                    'fast courier, fresh batch',
                    'highly useful during winter school mornings',
                    'glad I picked the full shield combo',
                ],
                'four' => [
                    'great winter kit.. delivery took 5 days during cold snap',
                    'kids love the gummies, kadha needed warm water for my younger one',
                    'nice combo value.. wish kadha bottle size was bigger',
                    'very helpful in Dec cold, outer box got wet slightly in transit rain bt inner items safe',
                    'good seasonal pack, slightly costly without promo',
                    'both products worked well, bottle thread gets a bit sticky if not wiped',
                    'taste is good, took 2 weeks of regular use to feel strong routine',
                    'handy winter pack, 4 stars for shipping speed',
                    'kids take it ok, measuring spoon inside would be nice touch',
                    'good quality and clean herbs',
                    'nice combo during winter sale',
                    'helped soothe throat fast, gummies finished quicker than kadha',
                    'delivered cleanly, good packaging',
                    'overall useful pack for chilly mornings',
                    'decent savings compared to buying separate',
                    'my son takes both happily, 4 stars',
                    'fresh manufacturing date received',
                    'good option to avoid harsh OTC syrups',
                ],
                'three' => [
                    'gummies loved by kid bt liquid kadha took convincing first few days',
                    'kadha bottle got finished faster than gummies since whole house used it',
                    'delivery took 6-7 days in peak December',
                    'price slightly on higher side without discount code',
                    'ok pack.. kadha cap a bit sticky',
                    'average outer packing though both bottles intact',
                ],
            ],
            default => [ // Complete Care Combo, Total Nutrition Kit, Same Double Combo
                'five' => [
                    'complete daily nutrition sorted in one combo!! kids love it',
                    'much better value than buying bottles individually',
                    'ordered double pack so we dont run out mid-month',
                    'both picky kids take it smoothly without crying',
                    'all essentials covered in one clean box',
                    'packaging was solid, all jars sealed fresh',
                    'fast delivery to Pune, started using same evening',
                    'great combo for working parents who dont want daily vitamin battles',
                    'my 6yo and 8yo both enjoy the taste',
                    'saved decent money applying combo coupon',
                    'second time ordering this kit, quality stays consistent',
                    'covers immunity + daily growth gaps nicely for fussy eaters',
                    'grandmother manages giving it effortlessly when im away',
                    'clean ingredients, zero fishy or bitter aftertaste',
                    'love stocking up with double pack every 2 months',
                    'kids remind me daily right after breakfast',
                    'no artificial medicine smell, tastes fruity and gentle',
                    'very convenient.. one checkout sorts whole routine',
                    'expiry dates are 12+ months away so stocking 2 jars is safe',
                    'husband checked nutrition panel and was really impressed',
                    'helpful when kids eat selective home food only',
                    'fewer clinic visits and better daily energy lately',
                    'child lock caps are great when toddler is around',
                    'no tummy issues or constipation at all',
                    'ordered for my nephew and niece, their mom thanked me twice',
                    'realy happy with bundle pricing and courier speed',
                    'kids dont treat it like medicine which is huge',
                    'smooth chewing texture, even 5yo handles well',
                    'neat kit box, good enough even for gifting young parents',
                    '3rd repeat purchase now.. staple in our kitchen',
                    'helped bridge fruit and dry fruit skipping habits',
                    'delivery arrived in 2 days in Bangalore',
                    'fresh batch with intact seals on all bottles',
                    'great support for active school + sports kids',
                    'no sticky mess like liquid syrups',
                    'my twin boys happily share the combo every month',
                    'good option for long family travel too',
                    'honestly worth buying pack of 2 instead of single jar',
                    'saw nicer appetite and morning freshness after 4 weeks',
                    'tastes pleasant without extreme sugary coating',
                    'zero complaints from either kid',
                    'safe and reliable daily supplement routine',
                    'easy to carry jar sizes',
                    'friends in apartment complex also ordered after seeing ours',
                    'timely updates on whatsapp/delivery, very smooth',
                    'great combo discount compared to MRP',
                    'kid finishes whole routine before school bus arrives',
                    'satisfied mom.. keeps me stress free about daily nutrition',
                    'clean labels, vegetarian friendly',
                    'no drowsiness, no hyperactivity, just balanced taste',
                    'good consistent texture across batches',
                    'saved shipping effort with full kit',
                    'ordered before summer camp, super handy',
                    'grandkids always look forward to it after dinner',
                    'best decision switching from chalky tablets to these',
                    'very happy with product quality',
                    'arrived undamaged even in rainy week',
                    'daughter enjoys flavor and reminds us daily',
                    'practical kit for Indian families',
                    'fresh stock delivered, zero damage',
                    'good overall experience, will reorder',
                    'nice sturdy packaging, child safe lids',
                    'helps fill nutrition gaps cleanly',
                    'kids love the taste every single day',
                    'worth every penny on combo offer',
                    'simple 2-minute daily habit now',
                    'my son loves it alot ty',
                    'great product bundle overall',
                    'reliable quality every order',
                    'happy customer, 5 stars',
                ],
                'four' => [
                    'good combo value.. courier took 5 days to reach Surat',
                    'kids like it alot, price feels bit high when not on discount',
                    'very convenient kit, outer carton slightly dented bt jars safe',
                    'nice daily routine combo, wish custom flavor mix was available',
                    'good quality.. 1 jar finished slightly faster than the other',
                    'easy for picky kids, let see results over 2 months',
                    'fresh batch received, child lock lid takes firm press to open',
                    'good value during sale, regular price bit steep',
                    'kids enjoy taste, delivery guy called late afternoon',
                    'nice clean ingredients, overall 4 stars',
                    'helpful bundle, saves ordering twice',
                    'my daughter liked it more than my son initially, now both eat',
                    'solid packaging, reached safely',
                    'good quality supplement pack for school kids',
                    'taste is pleasant, wish refill pouch existed to cut plastic',
                    'delivered 1 day late otherwise great kit',
                    'convenient for monthly stock up',
                    'happy so far, 3 weeks into the pack',
                ],
                'three' => [
                    'good concept bt delivery took 6-7 days in tier 2 town',
                    'taste is alright, elder kid eats fine younger one picky',
                    'slightly expensive for middle class monthly budget without coupon',
                    'few gummies stuck slightly in summer parcel heat',
                    'kit is fine bt wish one smaller trial pack was available first',
                    'outer box packaging could be stronger though contents safe',
                ],
            ],
        };

        $sharedLongFive = [
            'My 7 year old is the most fussy eater you can imagine.. wont eat fruits, throws away greens from paratha, refuses dry fruits in milk. Earlier we wasted money on two chemist vitamin syrups that just sat in the fridge till expiry. Tried this after a friend in our apartment suggested it and honestly the biggest relief is he eats it right after breakfast himself without a single reminder now.',
            'We stay in a joint family in Pune so before ordering anything for kids my mother in law reads every single ingredient on the label. She was sceptical about gummies first thinking it will be pure candy sugar, bt after checking nutrition info and seeing zero artificial junk she is the one who gives it to both grandkids after lunch daily. Delivered in 3 days with fresh mfg date.',
            'Ordered our third bottle last week. Earlier every weather change meant calling the pediatrician or missing school classes for 3-4 days, plus morning tiredness before 7am school bus. Since making this part of our daily routine alongside regular ghar ka khana, energy levels stay much steadier and clinic trips have definitely reduced over last two months.',
            'Tried so many options earlier — chalky chewables, bitter syrups that stained school uniform, powder mixes that stayed at bottom of milk glass. Honestly nothing lasted beyond one week. With NutriBuddy my daughter reminds ME in the evening if we forgot after snacks. Taste is fruity and mild without heavy synthetic perfume smell.',
            'Bought this for my nephew who stays with us during weekdays while his parents work late shifts. Packing his school tiffin and making him take basic nutrition used to be a 15 minute debate every morning. Now it takes ten seconds before shoes and school bag, zero tantrums, and his tummy stays totally comfortable on it.',
            'I usually dont write reviews online bt had to write for this one bcz it genuinely helped break our morning battle. Both my kids aged 6 and 9 used to skip half their breakfast. Not saying this replaces real food obviously, we still push dal sabzi and fruits, bt as a daily bridge when they refuse veggies it gives great peace of mind.',
            'Packaging deserves mention first — outer cardboard box was tight, jar had child-safe push-and-turn cap and fresh inner induction seal, batch was only one month old with 16+ months shelf life left. Tastewise it is soft and easy for smaller kids to chew cleanly without sticking between teeth like some cheap brands.',
            'My sister in Bangalore told me about NutriBuddy when we met for Diwali holidays and let my son try one from her jar. He liked it so much i ordered right from train back to Jaipur. Reached before we expected, zero leakage or melted texture, and now he finishes his milk fast just to get his daily piece after dinner.',
            'Was slightly hesitant bcz pricing looks a bit higher than local medical store drops, bt honestly if a kid refuses to swallow drops and half bottle goes down the sink, cheap is actually expensive. Here my daughter eats every single one happily till the last piece in the jar. Used prepaid discount coupon so landed at very fair cost.',
            'Started giving this right after my son recovered from seasonal viral weakness last month when his appetite was completely gone. First week we didnt notice much, bt by week 4 his evening play stamina on cycle and tuition focus felt way closer to normal. Happy that it never caused any acidity or constipation unlike iron syrups.',
            'My husband checks nutrition facts way too carefully before allowing any packaged item for kids, and even he gave a thumbs up after comparing sugar per serving and clean herb/vitamin ratios. Kids think they are getting an evening treat after homework which honestly saves so much parenting stress on weekdays.',
            'Bought 2 packs before summer vacation travel to Nainital and Udaipur bcz carrying glass syrup bottles in suitcase always leaks everywhere. These jars fit straight in handbag, child lock kept my 3yo nephew from opening it himself, and daily routine stayed unbroken even during 10 days of hotel food.',
            'Honestly biggest difference for us is consistency. Even the best supplement fails if kids spit it out on day 4. My 8yo boy takes this cleanly every single day without water, never complains about weird vitamin aftertaste, and his afternoon sluggishness after returning from school bus has noticeably dropped over past 6 weeks.',
            'Gifted this along with story books for my twin niece and nephew and their mom called three weeks later asking for the website link to reorder. Both kids are picky about textures bt loved the chew here. Good customer support too when i called regarding pin code delivery estimate.',
            'We follow vegetarian diet at home so finding kid supplements without gelatin or fishy omega smell is genuinely tough. Checked clearly before ordering and very satisfied that the base and active ingredients are vegetarian friendly, mild tasting, and gentle even when taken before heavy meals.',
            'Used NutriBuddy earlier for immunity and now repeating every month without fail. Not magic overnight obviously, takes 3 to 5 weeks of daily habit alongside proper sleep and home food, bt seeing fewer school sick leaves in term 2 made my wife and me complete regulars here.',
            'Delivered neatly to Kochi in 4 days. My daughter has sensitive digestion so we tested carefully for first week — zero tummy upset, soft chew texture even for milk teeth, and nice pleasant berry/fruit taste without leaving artificial color stain on tongue or fingers.',
            'As a working single parent juggling office calls and evening tuition drop-offs, keeping nutrition simple matters alot. One bottle sits cleanly on dining table and my 10yo takes it responsibly on her own after lunch. Saves mental load and actually works well with regular home meals.',
            'Ordered during monthly combo sale after comparing three D2C kids brands. Two things stood out cleanly: ingredients feel balanced rather than overloaded with megadoses, and taste isnt overly sugary like roadside jelly candy. Both my kids look forward to it without asking for more than daily dose.',
            'Grandfather keeps track of expiry dates and dosage in a small diary at home, and even he commented how well-sealed and clear the jar label is. Simple dosage instructions, no confusing dropper marks, and my grandson happily takes it right before wearing school socks.',
            'Reordered 4th time today. First bottle we tried just to see if kid accepts taste, second bottle saw steadier daily routine, and by third bottle even school class teacher noted better energy and participation in morning assembly and sports period.',
            'Honestly very few brands focus properly on Indian kids routine without dumping glucose syrup on top. Neat jar, child-safe lid works properly, consistent texture from top piece to last piece at the bottom, and courier updates came cleanly on WhatsApp.',
        ];

        $sharedLongFour = [
            'Overall very satisfied with taste and ingredient quality — my 7yo daughter actually asks for it herself after dinner which never happened with syrups. Giving 4 stars only because courier took 5 days to reach Lucknow and outer box corner looked slightly squished in transit, though bottle seal inside was completely intact.',
            'Good genuine product for fussy eaters. My elder boy loves the flavor and has been regular for 5 weeks now, younger one took a few days to get used to chewing texture. Only suggestion is pricing feels slightly on higher side if ordering every month without a coupon code or combo deal.',
            'Bought after reading ingredients carefully and taste definitely passes kid test cleanly. Seen nice consistency over 3 weeks, zero stomach discomfort. Would really love if NutriBuddy offered a 60-count value bottle for two-kid households so we dont run out mid-month.',
            'Product itself deserves 5 stars — clean label, zero artificial smell, kid takes without fuss. Cut 1 star strictly for delivery partner calling twice and delaying drop by a day in Surat. Otherwise fresh manufacturing batch with long expiry and solid seal.',
            'Using since one month now. My son likes it alot and his morning crankiness before school seems lower, though still waiting to judge full long-term impact through monsoon season. Bottle lid takes a firm press-and-turn which is great for safety around toddlers.',
            'Nice everyday supplement that doesnt feel medicinal. Both my nephew and niece take it happily after tuition. Wish the jar size was slightly bigger or shipping threshold for free delivery was lower when buying just single pack.',
            'Good experience overall. Flavor is mild and kid-approved without feeling overly sweet. One minor thing — during April afternoon transit, 3-4 gummies near the bottom stuck slightly together, easily separated after keeping in cool cupboard.',
            'Decent pricing during sale offer and clean packaging. Daughter takes it willingly alongside breakfast. Lets see after finishing 2 full months before calling huge results, bt as a hassle-free daily habit it works way better than liquid vitamin bottles.',
        ];

        $sharedLongThree = [
            'Product quality and packaging seem genuine and fresh batch was delivered, bt delivery took almost 7 days to reach Coimbatore without clear tracking updates for 2 days. Also with two kids sharing one bottle it finishes too fast for the price.',
            'My elder daughter liked the taste fine, bt my super picky 5yo son still only eats it once every 2-3 days rather than daily. Not brand fault totally since kids differ, bt wish there was a smaller 10-day trial pouch before committing to full jar.',
            'Good ingredients on paper and jar seal was intact, bt parcel sat in summer courier van so gummies arrived slightly soft and sticky inside bottle. Kept in dry pantry and texture settled ok, though summer insulated packing could help.',
            'Decent overall bt feels slightly expensive for monthly repeat unless you stack combo offer + prepaid discount. Taste is mild which is healthy, though kids expecting sweet fruit candy flavor take 3-4 days to adjust.',
            'Ordered first time to test before buying big combo. Packaging and expiry date were clean, bt courier guy delayed twice over weekend. Too early after 12 days to judge big changes, will update if we reorder next month.',
        ];

        $themeLongFive = match ($theme) {
            'brain' => [
                'Finding vegetarian DHA with Brahmi that doesnt smell like fish oil or taste like bitter herbs felt impossible until we tried these. My 8 year old refuses almonds and walnuts no matter how i hide them in kheer or laddoo. After 5 weeks on this daily, his sitting focus during evening math homework and spelling revision is noticeably calmer.',
                'Bought this right before second term started bcz my daughter would get distracted every 5 minutes during reading practice and complain of eye/screen tiredness after school tabs. She calls these her brain gummies and never misses a single day. Zero fishy burps, gentle on tummy, and teacher mentioned nicer participation in class quiz.',
                'Checked carefully with my cousin who is a pediatric dietician before buying — she liked that Brahmi and algal DHA are balanced calmly without stimulants or weird caffeine-style herbs. Ordered 3rd jar now for my 9yo boy, no messy dropper bottles anymore.',
                'My grandson lives with us in Nagpur and hates dry-fruit milk shakes completely. Giving him brain + brahmi in clean chewable form solved our daily morning tension. Within 4-5 weeks he seems fresher in early morning tuition and memorizes tables faster without getting irritated.',
            ],
            'immunity' => [
                'Every single monsoon used to follow the exact same script in our home — school starts, kid catches cold from school bus, fever hits right before unit test, doctor puts on antibiotics again. Since starting these multivitamin gummies daily 3 months back along with warm home food, colds have been way milder and fewer clinic visits.',
                'My 5 year old eats only dal chawal and plain dosa, pushes away every vegetable and fruit on the plate. Pediatrician suggested regular daily multivitamin support, bt she spat out chalky chewables and cried at syrups. These immunity gummies she asks for herself right after brushing in the morning.',
                'Ordered 3 jars across past 3 months for my active 10yo who plays cricket daily at 5pm and used to come home totally drained. Energy holds up better through evening homework, zero tummy upset, and no artificial medicine aftertaste at all.',
                'During Delhi winter pollution and weather swings in November, both my kids usually spend half the month sneezing. Adding these immunity gummies every morning after breakfast gave solid daily micronutrient backup alongside haldi milk at night.',
            ],
            'kadha' => [
                'Anybody with small kids in North India knows the struggle of forcing bitter homemade tulsi-kali mirch kadha down their throat — half gets spilled on shirt and rest ends in tears. Tried NutriBuddy Tasty Kadha during December morning cough season and could not believe my 6yo actually finished the spoon and asked for lukewarm water after without crying!!',
                'Used this consistently whenever night AC or winter morning bus caused dry throat tickle and sneezing. Unlike chemical OTC cough syrups that leave my daughter sleepy through first 3 school periods, this is gentle, zero drowsiness, and soothing herbal warmth settles throat cleanly in 2-3 days.',
                'Even my 68-year-old father tasted half spoon when checking it for my son and ended up taking it himself during monsoon sore throat haha. Tulsi, ginger and honey balance is spot on — warm comfort without burning tiny tongues like strong pepper mixes.',
                'Zero leakage in transit thanks to tight cushioned packaging around the bottle. We kept one bottle handy through pollution season in Gurgaon and rainy weeks; saved us twice from midnight coughing fits when weather suddenly turned chilly.',
            ],
            'sibling' => [
                'Having two school-going kids aged 6 and 9 means buying single bottles always ends in fights over whose jar is finishing faster, plus paying double delivery tracking headache every 2 weeks. Sibling Pack sorted our entire month in one clean box and worked out way cheaper per gummy too.',
                'My twin girls both refuse veggies equally, so ordering solo packs kept running out right around week 2 every month. With Sibling Pack both jars arrived sealed fresh with 15+ months expiry, zero jealousy between them at morning breakfast, and neat savings with checkout coupon.',
                'Both my son and younger niece stay with my parents after school until we return from office. Having Sibling Pack clearly labeled makes it super easy for dadi to give each child daily without calling us to check doses or running out unexpectedly.',
                'Tried single jars for 2 months first, then switched straight to Sibling Pack once we saw both boys loved the taste. Clean delivery in 3 days to Ahmedabad, sturdy box packaging, and easy 1-order monthly restock.',
            ],
            'exam' => [
                'Bought Exam Ready pack 6 weeks ahead of my sons 7th std annual exams when late revision and coaching tests were draining him completely. Noticeably better alertness without sugary chocolate snacks or caffeine drinks, and crucially he did not fall sick during February weather shift right before finals.',
                'Exam stress always ruins my daughters appetite — she skips fruits and drinks barely half glass milk in test week. Having brain + immunity nutrition together kept her energy calm and steady through 3 weeks of Olympiads and unit tests without any morning dullness.',
                'Ordered for my 12yo nephew preparing for scholarship tests while juggling school homework. No drowsy herbs, clean vegetarian formula, and having both mental focus + daily immunity in one bundle avoided buying two separate brands.',
                'Started a month before half-yearly exams on friend advice. Taste is mild and kid friendly, zero tummy heaviness before early 7:30am exam reporting time, and his teacher even commented on sharper afternoon paper focus.',
            ],
            'winter' => [
                'In Delhi NCR, December to February means cold 7am school bus, smog, and nonstop nose block every alternate week. Winter Shield combo combining immunity gummies + tasty kadha became our literal winter survival kit — kids take gummies after breakfast and warm kadha at bedtime without any drama.',
                'Best seasonal bundle we bought this year. Usually we buy expensive chemist syrups for cough plus separate vitamin drops which kids hate. Here both bottles taste great, zero daytime drowsiness during winter classes, and we saved nicely vs buying individual packs.',
                'My grandchildren stay in Shimla where winter mornings drop freezing cold. Ordered Winter Shield straight to my sisters house — reached well packed without a single drop leaked, and both kids loved the routine right from day one.',
                'Saved us from missed annual day function in December when whole section was coughing. Kadha soothes scratchy throat fast after ice cream sneaks haha, while gummies keep daily vitamin cover steady through short cloudy days.',
            ],
            default => [
                'Bought the full combo kit instead of guessing single bottles and honestly it worked out much smarter financially and routine-wise. All jars came sealed fresh in one solid outer box, expiry dates are well over a year away, and my picky eaters finish both without any fuss.',
                'Having the double/complete pack stops those annoying mid-month out-of-stock moments when kids suddenly want their gummy and the jar is empty. Both my kids aged 5 and 8 enjoy the taste equally, no synthetic candy aftertaste, and clean nutrition label.',
                'As busy working parents we just wanted one reliable kit covering daily immunity and energy gaps for fussy eaters without tracking 4 different brands. Easy checkout with coupon savings, fast delivery to Bangalore in 2 days, and repeating every second month cleanly.',
                'Gifted this full nutrition kit to my cousin for her two school-going boys during housewarming visit and she ended up reordering twice herself. Thoughtful combo, child-safe lids, zero upset tummy, and genuinely practical for Indian households.',
            ],
        };

        $fivePool = array_values(array_unique(array_merge($specific['five'], $sharedFive)));
        $fourPool = array_values(array_unique(array_merge($specific['four'], $sharedFour)));
        $threePool = array_values(array_unique(array_merge($specific['three'], $sharedThree)));
        $longFivePool = array_values(array_unique(array_merge($themeLongFive, $sharedLongFive)));
        $longFourPool = array_values(array_unique($sharedLongFour));
        $longThreePool = array_values(array_unique($sharedLongThree));

        return [
            'five' => $fivePool,
            'four' => $fourPool,
            'three' => $threePool,
            'long_five' => $longFivePool,
            'long_four' => $longFourPool,
            'long_three' => $longThreePool,
        ];
    }

    /** @return list<string> */
    private function indianParentNames(): array
    {
        return [
            'Priya Sharma', 'Rohit Verma', 'Anjali Menon', 'Suresh Reddy', 'Neha Gupta',
            'Kavita Joshi', 'Deepak Kulkarni', 'Meenakshi Sundaram', 'Pooja Patel', 'Rakesh Chauhan',
            'Sneha Nair', 'Arvind Deshmukh', 'Vandana Sinha', 'Harish Bansal', 'Sunita Agarwal',
            'komal mishra', 'rajesh tiwari', 'Swati Chatterjee', 'Prakash Patil', 'Divya Krishnan',
            'Ashish Kulkarni', 'Mamta Goyal', 'Nitin Malhotra', 'Rekha Chawla', 'Brijesh Patel',
            'Savita Devi', 'Vinod Nair', 'Bhavna Shah', 'Pankaj Saxena', 'Geeta Pillai',
            'Tarun Kapoor', 'Sanjeev Bhatia', 'Pallavi Gokhale', 'Lakshmi Narayanan', 'Nandini Hegde',
            'Seema Khurana', 'Madhuri Naik', 'Praveen Kumar', 'Hemant Parekh', 'Shalini Tripathi',
            'Umesh Shetty', 'Anupama Sen', 'Gaurav Bhat', 'Preeti Choudhary', 'Kalyani Rao',
            'Sandeep Arora', 'Varsha Kulkarni', 'Mukesh Jain', 'Archana Dubey', 'Nikhil Sood',
            'Karthik Subramanian', 'Rupali Bhosale', 'Alok Pandey', 'Kalpana Iyengar', 'Rajan Menon',
            'Poonam Sethi', 'Chitra Balasubramanian', 'Vivek Thakur', 'Aparna Mukherjee', 'Shrikant Kale',
            'Nirmala Kumari', 'Dinesh Yadav', 'Ritu Chhabra', 'Amitabh Roy', 'Sonia Gill',
            'amit sharma', 'neetu singh', 'rahul desai', 'smita patil', 'vikas mehta',
            'Meera Krishnan', 'Ramesh Iyer', 'Kishore Babu', 'Harshvardhan Joshi', 'Suhasini Reddy',
            'Manish Tiwari', 'Shruti Kulkarni', 'Kiran Deshpande', 'Anand Mishra', 'Rajeshwari Rao',
            'Yogesh Mehta', 'Vikram Singh', 'Radha Krishnan', 'pooja verma', 'deepika nair',
            'Abhishek Sengupta', 'Shweta Srivastava', 'Mohit Rastogi', 'Gayatri Venkat', 'Chetan Solanki',
            'Nisha Khandelwal', 'Sumit Banerjee', 'Rohini Gokarn', 'Prashant Wagh', 'Aarti Kaushik',
            'Gopalakrishna Bhat', 'Sarita Bhardwaj', 'Kunal Shah', 'Vasudha Kamath', 'Tushar Sawant',
            'Hema Malini R', 'Raghavendra Rao', 'Sangeeta Kulkarni', 'Siddharth Kapoor', 'Priti Chavan',
            'Devika Menon', 'Maheshwar Reddy', 'Payal Jindal', 'Narendra Chauhan', 'Shobha Hegde',
            'Anuradha Ghosh', 'Kamlesh Prajapati', 'Roshni Parekh', 'Ajay Tomar', 'Uma Maheshwari',
            'Sachin Tendolkar K', 'monika aggarwal', 'arjun nair', 'kiran patel', 'renuka rao',
            'Girish Kamat', 'Vaishali Pawar', 'Manojit Das', 'Jayanthi Subramaniam', 'Kapil Tandon',
            'Suchitra Bose', 'Rishabh Goel', 'Anitha Gowda', 'Devendra Rawat', 'Shilpa Phadke',
            'Tejaswini Joshi', 'Balaji Venkatesh', 'Nidhi Maheshwari', 'Piyush Mittal', 'Veena Shenoy',
            'Saurabh Kakkar', 'Lata Deshpande', 'Pradeep Nambiar', 'Kriti Ahuja', 'Harpreet Kaur',
            'Gurpreet Singh', 'Navneet Kaur', 'Jaspreet Gill', 'Maninder Bedi', 'Simran Walia',
            'Farhan Siddiqui', 'Ayesha Khan', 'Zoya Ansari', 'Imran Qureshi', 'Sana Shaikh',
            'Shabnam Begum', 'Sameer Shaikh', 'Rizwan Ahmed', 'Heena Patel', 'salma banu',
            'Maria Dsouza', 'Josephine Fernandes', 'Thomas Mathew', 'Susan Verghese', 'merlin jose',
            'Parul Bhatt', 'Jignesh Modi', 'Dhara Vyas', 'Hitesh Trivedi', 'Nirali Parikh',
            'Kinnari Dave', 'Mitali Shah', 'Chirag Mehta', 'Kinjal Desai', 'Darshan Thakkar',
            'Smita Sathe', 'Amol Jadhav', 'Tejal Rane', 'Yogini Kulkarni', 'Swapnil More',
            'Manisha Shinde', 'Pradnya Gokhale', 'Omkar Joshi', 'Madhavi Gadgil', 'Suhas Patwardhan',
            'Keerthi Reddy', 'Srinivasulu Naidu', 'Padmavathi Devi', 'Venkatesh Murthy', 'Lavanya Prasad',
            'Anusha Shetty', 'Chaitanya Rao', 'Haritha Goud', 'Pranathi Raju', 'Bharathi Devi',
            'Sudha Ramaswamy', 'Murali Krishnan', 'Revathi Natarajan', 'Senthil Kumar', 'Bhuvana Prakash',
            'Kaveri Rajagopal', 'Ganeshan S', 'Vidya Chandrasekar', 'Subhashini M', 'Arulmozhi V',
            'Indrani Dutta', 'Soumya Chatterjee', 'Debashis Roy', 'Rumpa Sen', 'Mousumi Chakraborty',
            'Panchali Sarkar', 'Anirban Ghosh', 'Tania Biswas', 'Sutapa Dasgupta', 'Arindam Mondal',
            'Rashmi Ranjan', 'Smita Mohanty', 'Subrat Patnaik', 'Bidyut Panda', 'Nibedita Sahoo',
        ];
    }
}
