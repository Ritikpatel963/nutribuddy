<?php

namespace Tests\Feature;

use App\Models\DietSubscription;
use App\Models\Nutrition\Child;
use App\Models\Nutrition\ChildAssessment;
use App\Models\Nutrition\NutritionTip;
use App\Models\Nutrition\QuestionnaireQuestion;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Nutrition\ChildProfileService;
use App\Services\Nutrition\ComboEngine;
use Database\Seeders\QuestionnaireQuestionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * C1e: GET questionnaire/child/{child} without ?plan= defaults to the child's
 * highest usable paid plan (or the latest assessment level, whichever is higher).
 */
class QuestionnaireDefaultPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private Child $child;

    /** @var array<string, SubscriptionPlan> */
    private array $plans = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['basic', 'plus', 'pro', 'premium'] as $slug) {
            $this->plans[$slug] = SubscriptionPlan::create([
                'name' => ucfirst($slug),
                'slug' => $slug,
                'price' => 0,
                'is_active' => true,
            ]);
        }

        $order = 1;
        foreach (['1 Basic', '2 Plus', '3 Pro', '4 Premium'] as $model) {
            for ($i = 1; $i <= 2; $i++) {
                QuestionnaireQuestion::create([
                    'model' => $model,
                    'section' => $model.' section',
                    'question' => "Question {$model} #{$i}",
                    'answer_type' => 'Text',
                    'sort_order' => $order++,
                    'is_optional' => true,
                ]);
            }
        }

        $this->parent = User::factory()->create();
        $this->child = Child::create(['user_id' => $this->parent->id, 'name' => 'Default Kid', 'sex' => 'boy']);
        ChildAssessment::create([
            'child_id' => $this->child->id,
            'model_level' => 'basic',
            'current_weight_kg' => 20,
            'current_height_cm' => 115,
            'diet_type' => 'vegetarian',
        ]);
    }

    private function subscribe(string $slug, ?\DateTimeInterface $expires = null): void
    {
        DietSubscription::create([
            'user_id' => $this->parent->id,
            'child_id' => $this->child->id,
            'subscription_plan_id' => $this->plans[$slug]->id,
            'model' => ucfirst($slug).' (Monthly)',
            'status' => 'active',
            'payment_status' => 'paid',
            'amount_paid' => 299,
            'razorpay_order_id' => 'cf_default_'.$slug.'_'.uniqid(),
            'starts_at' => now()->subDay(),
            'expires_at' => $expires ?? now()->addDays(30),
        ]);
    }

    private function questionTexts($response): array
    {
        return $response->viewData('questions')->flatten()->pluck('question')->all();
    }

    public function test_without_plan_param_the_paid_plus_plan_is_used(): void
    {
        $this->subscribe('plus');

        $response = $this->actingAs($this->parent)
            ->get(route('frontend.nutrition.questionnaire.child', $this->child->id))
            ->assertOk();

        $this->assertSame('plus', $response->viewData('plan')->slug);
        $this->assertSame(['Question 2 Plus #1', 'Question 2 Plus #2'], $this->questionTexts($response));
    }

    public function test_without_plan_param_the_highest_paid_plan_wins(): void
    {
        $this->subscribe('plus');
        $this->subscribe('premium');

        $response = $this->actingAs($this->parent)
            ->get(route('frontend.nutrition.questionnaire.child', $this->child->id))
            ->assertOk();

        $this->assertSame('premium', $response->viewData('plan')->slug);
        // Basic is already answered, so Plus + Pro + Premium questions are shown (6).
        $this->assertCount(6, $this->questionTexts($response));
    }

    public function test_expired_paid_plan_is_ignored_and_assessment_level_is_used(): void
    {
        $this->subscribe('plus', now()->subDay());

        $response = $this->actingAs($this->parent)
            ->get(route('frontend.nutrition.questionnaire.child', $this->child->id))
            ->assertOk();

        $this->assertSame('basic', $response->viewData('plan')->slug);
    }

    public function test_explicit_plan_param_is_never_overridden(): void
    {
        $this->subscribe('plus');

        $response = $this->actingAs($this->parent)
            ->get(route('frontend.nutrition.questionnaire.child', $this->child->id).'?plan=basic')
            ->assertOk();

        $this->assertSame('basic', $response->viewData('plan')->slug);
    }

    public function test_no_subscription_keeps_the_existing_assessment_level_default(): void
    {
        $response = $this->actingAs($this->parent)
            ->get(route('frontend.nutrition.questionnaire.child', $this->child->id))
            ->assertOk();

        $this->assertSame('basic', $response->viewData('plan')->slug);
        $this->assertSame(['Question 1 Basic #1', 'Question 1 Basic #2'], $this->questionTexts($response));
    }

    public function test_stepper_steps_are_clickable_and_allow_free_navigation(): void
    {
        $newUser = User::factory()->create();

        $response = $this->actingAs($newUser)
            ->get(route('frontend.nutrition.questionnaire', ['plan' => 'premium']))
            ->assertOk();

        $response->assertSee('onclick="qzGoToStep(1)"', false)
            ->assertSee('onclick="qzGoToStep(2)"', false)
            ->assertSee('onclick="qzGoToStep(3)"', false)
            ->assertSee('onclick="qzGoToStep(4)"', false)
            ->assertSee('data-step="4"', false);

        $js = file_get_contents(public_path('js/questionnaire.js'));
        $this->assertStringContainsString('function qzGoToStep(to', $js);
        $this->assertStringContainsString('function qzValidateAllPanels()', $js);
        $this->assertStringContainsString('if (!qzValidateAllPanels()) return;', $js);
        $this->assertStringContainsString("function qzGo(from, to) {\n    qzGoToStep(to);\n}", str_replace("\r\n", "\n", $js));
    }

    public function test_guest_sees_login_modal_check_before_filling_diet_chart_forms(): void
    {
        $questionnaireResponse = $this->get(route('frontend.nutrition.questionnaire', ['plan' => 'basic']))
            ->assertOk();

        $questionnaireResponse->assertSee('id="nbLoginModal"', false)
            ->assertSee('function openLoginModal(', false)
            ->assertSee('window.isUserLoggedIn = false;', false);

        $dietChartResponse = $this->get(route('diet_chart'))
            ->assertOk();

        $dietChartResponse->assertSee('isLoggedIn: false,', false);

        $qzJs = file_get_contents(public_path('js/questionnaire.js'));
        $this->assertStringContainsString('function qzPromptLoginBeforeForm(', $qzJs);
        $this->assertStringContainsString("if (window.isUserLoggedIn === false) {\n        qzPromptLoginBeforeForm();", str_replace("\r\n", "\n", $qzJs));
        $this->assertStringContainsString("qzMain.addEventListener('click', guardUnauthenticatedForm, true);", $qzJs);

        $homeJs = file_get_contents(public_path('js/home-diet-questionnaire.js'));
        $this->assertStringContainsString('function promptHomeDietLogin(', $homeJs);
        $this->assertStringContainsString("form.addEventListener('click', guardHomeDietBeforeFill, true);", $homeJs);

        $paymentJs = file_get_contents(public_path('assets/js/pages/diet-chart-payment.js'));
        $this->assertStringContainsString('window.nutribuddyConfig.isLoggedIn === false', $paymentJs);
    }

    public function test_multi_select_none_option_is_marked_exclusive(): void
    {
        $allergyQ = QuestionnaireQuestion::create([
            'model' => '1 Basic',
            'section' => 'B · Food Frame',
            'question' => 'Allergies & intolerances',
            'answer_type' => 'Multi',
            'options_scale' => 'Dairy/Lactose / Nuts & seeds / Gluten-wheat / Egg / None',
            'sort_order' => 99,
            'is_optional' => false,
        ]);

        $newUser = User::factory()->create();
        $response = $this->actingAs($newUser)
            ->get(route('frontend.nutrition.questionnaire', ['plan' => 'basic']))
            ->assertOk();

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/data-val="None"\s+data-qz-exclusive-chip="true"/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-val="Dairy\/Lactose"\s+data-qz-exclusive-chip="true"/', $html);

        $qzJs = file_get_contents(public_path('js/questionnaire.js'));
        $this->assertStringContainsString("const QZ_EXCLUSIVE_VALUES = ['none', 'none of the above', 'not sure', 'no preference'];", $qzJs);
        $this->assertStringContainsString('function qzIsExclusiveChip(chip)', $qzJs);
    }

    public function test_diagnosed_condition_renders_yes_no_text_input_and_food_frequency_and_periods_render_cleanly(): void
    {
        $diagQ = QuestionnaireQuestion::create([
            'model' => '1 Basic',
            'section' => 'B · Food Frame',
            'question' => 'Any diagnosed condition or medicine?',
            'answer_type' => 'Yes/No → text',
            'options_scale' => 'e.g. asthma, thyroid, none',
            'sort_order' => 12,
            'is_optional' => false,
        ]);

        $freqQ = QuestionnaireQuestion::create([
            'model' => '2 Plus',
            'section' => 'D · Food Frequency',
            'question' => 'Food-frequency snapshot',
            'answer_type' => 'Grid (rarely→daily)',
            'options_scale' => 'Fruit · Veg · Dal/pulses · Egg/Non-veg · Milk/curd · Junk/fried · Sugary drinks',
            'sort_order' => 19,
            'is_optional' => false,
        ]);

        $periodsQ = QuestionnaireQuestion::create([
            'model' => '4 Premium',
            'section' => 'G · History & Labs',
            'question' => 'Periods started? (girls)',
            'answer_type' => 'Choice',
            'options_scale' => 'Not yet / Yes → age started',
            'only_ask_if' => 'girl, age >= 9',
            'sort_order' => 32,
            'is_optional' => true,
        ]);

        $newUser = User::factory()->create();
        $response = $this->actingAs($newUser)
            ->get(route('frontend.nutrition.questionnaire', ['plan' => 'pro']))
            ->assertOk();

        // Q12: Yes/No -> text input (no food dropdown)
        $response->assertSee('id="diagYesNoRow_'.$diagQ->id.'"', false)
            ->assertSee('id="diagTextInput_'.$diagQ->id.'"', false)
            ->assertDontSee('id="diagFoodSelect_'.$diagQ->id.'"', false)
            ->assertSee('data-qz-scalar="true"', false);

        // Q19: Food-frequency snapshot dropdown + Rarely/Daily
        $response->assertSee('id="foodFreqSelect_'.$freqQ->id.'"', false)
            ->assertSee('<option value="Fruit">Fruit</option>', false)
            ->assertSee('<option value="Vegetables">Vegetables</option>', false)
            ->assertSee('<option value="Dal/pulses">Dal/pulses</option>', false)
            ->assertSee('<option value="Egg/Non Veg">Egg/Non Veg</option>', false)
            ->assertSee('id="foodFreqBtns_'.$freqQ->id.'"', false)
            ->assertSee('data-freq="Rarely"', false)
            ->assertSee('data-freq="Daily"', false);

        // Q32: Not yet / Yes -> started age input (never literal "Yes → age started")
        $response->assertSee('id="periodsRow_'.$periodsQ->id.'"', false)
            ->assertSee('data-val="Not yet"', false)
            ->assertSee('data-val="Yes"', false)
            ->assertSee('id="periodsAgeInput_'.$periodsQ->id.'"', false)
            ->assertDontSee('Yes → age started', false);

        // Backend accepts plain medical text, food-frequency string, and periods age string
        $this->actingAs($newUser)
            ->postJson(route('api.nutrition.questionnaire.submit'), [
                'plan_slug' => 'plus',
                'q_'.$diagQ->id => 'Asthma inhalers',
                'q_'.$freqQ->id => 'Fruit - Daily | Vegetables - Rarely',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_main_goal_allows_multiple_selection_and_maps_all_combo_categories(): void
    {
        $goalQ = QuestionnaireQuestion::create([
            'model' => '3 Pro',
            'section' => 'E · Goal',
            'question' => 'Main goal',
            'answer_type' => 'Choice',
            'options_scale' => 'Height & strength / Healthy weight gain / Weight management / Immunity / Brain & focus / Fix picky eating',
            'sort_order' => 22,
            'is_optional' => false,
        ]);

        $newUser = User::factory()->create();
        $response = $this->actingAs($newUser)
            ->get(route('frontend.nutrition.questionnaire', ['plan' => 'pro']))
            ->assertOk();

        $response->assertSee('(Select all that apply)', false)
            ->assertSee("qzSelectChip(this,'choiceRow_{$goalQ->id}','{$goalQ->id}',true)", false);

        $submitResponse = $this->actingAs($newUser)
            ->postJson(route('api.nutrition.questionnaire.submit'), [
                'plan_slug' => 'pro',
                'q_'.$goalQ->id => ['Height & strength', 'Immunity'],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $assessment = ChildAssessment::findOrFail($submitResponse->json('assessment_id'));
        $this->assertSame('Height & strength, Immunity', $assessment->main_goal);
        $this->assertSame(
            ['Height & strength', 'Immunity'],
            $assessment->answers()->where('question_id', $goalQ->id)->first()?->answer_value
        );

        NutritionTip::forceCreate([
            'benefit' => 'Strength & Muscle',
            'combination' => 'Dal + Rice',
            'science_reason' => 'Complete amino acids',
            'sex' => 'all',
        ]);
        NutritionTip::forceCreate([
            'benefit' => 'Immunity',
            'combination' => 'Amla + Honey',
            'science_reason' => 'Vitamin C boost',
            'sex' => 'all',
        ]);

        $tips = app(ComboEngine::class)->getCombos($assessment->main_goal);
        $this->assertEqualsCanonicalizing(
            ['Strength & Muscle', 'Immunity'],
            $tips->pluck('benefit')->all()
        );
    }

    public function test_birth_history_and_monthly_growth_update_are_removed_from_questionnaire(): void
    {
        $this->seed(QuestionnaireQuestionsSeeder::class);

        $this->assertDatabaseMissing('questionnaire_questions', ['question' => 'Birth history']);
        $this->assertDatabaseMissing('questionnaire_questions', ['question' => 'Monthly growth update']);
        $this->assertDatabaseHas('questionnaire_questions', ['question' => 'Main goal', 'answer_type' => 'Multi']);

        // Even if legacy DB rows exist prior to re-seeding, the questionnaire hides them.
        QuestionnaireQuestion::create([
            'model' => '4 Premium',
            'section' => 'G · History & Labs',
            'question' => 'Birth history',
            'answer_type' => 'Short form',
            'sort_order' => 30,
            'is_optional' => false,
        ]);
        QuestionnaireQuestion::create([
            'model' => '4 Premium',
            'section' => 'H · Monitoring & Context',
            'question' => 'Monthly growth update',
            'answer_type' => 'Numbers',
            'sort_order' => 36,
            'is_optional' => false,
        ]);

        $newUser = User::factory()->create();
        $response = $this->actingAs($newUser)
            ->get(route('frontend.nutrition.questionnaire', ['plan' => 'premium']))
            ->assertOk();

        $response->assertDontSee('Birth history', false)
            ->assertDontSee('Monthly growth update', false)
            ->assertSee('What worries you most?', false);
    }

    public function test_age_group_cards_hide_subtext_and_use_updated_icons(): void
    {
        QuestionnaireQuestion::create([
            'model' => '4 Premium',
            'section' => 'G · History & Labs',
            'question' => 'Growth-spurt / puberty stage (teens)',
            'answer_type' => 'Choice',
            'options_scale' => 'Pre / Early / Mid / Late',
            'sort_order' => 33,
            'is_optional' => false,
        ]);

        $newUser = User::factory()->create();
        $response = $this->actingAs($newUser)
            ->get(route('frontend.nutrition.questionnaire', ['plan' => 'premium']))
            ->assertOk();

        $response->assertSee('<div class="qz-sub-heading">Age Group</div>', false)
            ->assertSee('<span class="qz-age-emoji">🧒</span>', false)
            ->assertSee('<span class="qz-age-emoji">🧑</span>', false)
            ->assertSee('<span class="qz-age-emoji">🧑‍🎓</span>', false)
            ->assertSee('<span class="qz-age-emoji">🌟</span>', false)
            ->assertDontSee('class="qz-age-label"', false)
            ->assertDontSee('Toddler', false)
            ->assertDontSee('Pre-School', false);
    }

    public function test_family_history_none_option_is_exclusive(): void
    {
        $familyQ = QuestionnaireQuestion::create([
            'model' => '4 Premium',
            'section' => 'H · Monitoring & Context',
            'question' => 'Family history',
            'answer_type' => 'Multi',
            'options_scale' => 'Diabetes / Obesity / Thyroid / Deficiency / None',
            'sort_order' => 34,
            'is_optional' => false,
        ]);

        $newUser = User::factory()->create();
        $response = $this->actingAs($newUser)
            ->get(route('frontend.nutrition.questionnaire', ['plan' => 'premium']))
            ->assertOk();

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/id="choiceRow_'.$familyQ->id.'"\s+data-qz-exclusive="None"/', $html);
        $this->assertMatchesRegularExpression('/data-val="None"\s+data-qz-exclusive-chip="true"/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-val="Diabetes"\s+data-qz-exclusive-chip="true"/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-val="Obesity"\s+data-qz-exclusive-chip="true"/', $html);
    }

    public function test_last_worry_question_renders_multi_select_cards_and_submits_array(): void
    {
        $worryQ = QuestionnaireQuestion::create([
            'model' => '4 Premium',
            'section' => 'H · Monitoring & Context',
            'question' => 'Your biggest worry (free text)',
            'answer_type' => 'Text',
            'options_scale' => '—',
            'sort_order' => 37,
            'is_optional' => true,
        ]);

        $newUser = User::factory()->create();
        $response = $this->actingAs($newUser)
            ->get(route('frontend.nutrition.questionnaire', ['plan' => 'premium']))
            ->assertOk();

        $response->assertSee('What worries you most?', false)
            ->assertSee('Select all that apply', false)
            ->assertSee('Gets sick too often', false)
            ->assertSee('Focus &amp; memory issues', false)
            ->assertSee('Height / weight concerns', false)
            ->assertSee('Digestive issues', false)
            ->assertSee('Low energy / always tired', false)
            ->assertSee('Skin &amp; hair issues', false)
            ->assertSee('Sleep problems', false)
            ->assertSee("qzSelectWorryCard(this,'worryList_{$worryQ->id}','{$worryQ->id}')", false)
            ->assertSee('id="hidWorry_'.$worryQ->id.'"', false)
            ->assertSee('Submit &amp; Pay', false)
            ->assertDontSee('&amp;amp;', false);

        $submitResponse = $this->actingAs($newUser)
            ->postJson(route('api.nutrition.questionnaire.submit'), [
                'plan_slug' => 'premium',
                'q_'.$worryQ->id => ['Gets sick too often', 'Height / weight concerns'],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $assessment = ChildAssessment::findOrFail($submitResponse->json('assessment_id'));
        $this->assertSame(
            ['Gets sick too often', 'Height / weight concerns'],
            $assessment->answers()->where('question_id', $worryQ->id)->first()?->answer_value
        );
    }

    public function test_favourite_foods_renders_all_options_other_input_and_exclusive_no_specific(): void
    {
        $this->seed(QuestionnaireQuestionsSeeder::class);

        $favQ = QuestionnaireQuestion::where('sort_order', 17)->firstOrFail();
        $this->assertSame('Multi', $favQ->answer_type);

        $newUser = User::factory()->create();
        $response = $this->actingAs($newUser)
            ->get(route('frontend.nutrition.questionnaire', ['plan' => 'plus']))
            ->assertOk();

        $expectedOptions = [
            'Fruits',
            'Vegetables',
            'Milk &amp; dairy products',
            'Dal, pulses &amp; sprouts',
            'Roti, rice &amp; cereals',
            'Nuts &amp; seeds',
            'Eggs',
            'Non-vegetarian foods',
            'Fast food &amp; sweets',
            'Other (Please specify)',
            'No specific favourite food',
        ];

        foreach ($expectedOptions as $optHtml) {
            $response->assertSee($optHtml, false);
        }

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/data-val="No specific favourite food"\s+data-qz-exclusive-chip="true"/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-val="Fruits"\s+data-qz-exclusive-chip="true"/', $html);
        $response->assertSee('id="favOtherWrap_'.$favQ->id.'"', false)
            ->assertSee('id="favOtherInput_'.$favQ->id.'"', false)
            ->assertSee('id="hidFav_'.$favQ->id.'"', false)
            ->assertSee('data-qz-json="true"', false);

        $submitResponse = $this->actingAs($newUser)
            ->postJson(route('api.nutrition.questionnaire.submit'), [
                'plan_slug' => 'plus',
                'q_'.$favQ->id => ['Dal, pulses & sprouts', 'Roti, rice & cereals', 'paneer'],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $assessment = ChildAssessment::findOrFail($submitResponse->json('assessment_id'));
        $this->assertSame(
            ['Dal, pulses & sprouts', 'Roti, rice & cereals', 'paneer'],
            $assessment->answers()->where('question_id', $favQ->id)->first()?->answer_value
        );

        $this->assertSame([], app(ChildProfileService::class)->foodList(['No specific favourite food']));
    }

    public function test_disliked_foods_renders_all_options_other_input_and_exclusive_no_specific(): void
    {
        $this->seed(QuestionnaireQuestionsSeeder::class);

        $dislikeQ = QuestionnaireQuestion::where('sort_order', 18)->firstOrFail();
        $this->assertSame('Multi', $dislikeQ->answer_type);

        $newUser = User::factory()->create();
        $response = $this->actingAs($newUser)
            ->get(route('frontend.nutrition.questionnaire', ['plan' => 'plus']))
            ->assertOk();

        $expectedOptions = [
            'Fruits',
            'Vegetables',
            'Milk &amp; dairy products',
            'Dal, pulses &amp; sprouts',
            'Roti, rice &amp; cereals',
            'Nuts &amp; seeds',
            'Eggs',
            'Non-vegetarian foods',
            'Fast food &amp; sweets',
            'Other (Please specify)',
            'No specific food dislikes',
        ];

        foreach ($expectedOptions as $optHtml) {
            $response->assertSee($optHtml, false);
        }

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/id="favRow_'.$dislikeQ->id.'"\s+data-qz-exclusive="No specific food dislikes"/', $html);
        $this->assertMatchesRegularExpression('/data-val="No specific food dislikes"\s+data-qz-exclusive-chip="true"/', $html);
        $response->assertSee('id="favOtherWrap_'.$dislikeQ->id.'"', false)
            ->assertSee('id="favOtherInput_'.$dislikeQ->id.'"', false)
            ->assertSee('Please specify disliked foods (e.g. lauki, karela)', false)
            ->assertSee('id="hidFav_'.$dislikeQ->id.'"', false);

        $submitResponse = $this->actingAs($newUser)
            ->postJson(route('api.nutrition.questionnaire.submit'), [
                'plan_slug' => 'plus',
                'q_'.$dislikeQ->id => ['Vegetables', 'Dal, pulses & sprouts', 'karela'],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $assessment = ChildAssessment::findOrFail($submitResponse->json('assessment_id'));
        $this->assertSame(
            ['Vegetables', 'Dal, pulses & sprouts', 'karela'],
            $assessment->answers()->where('question_id', $dislikeQ->id)->first()?->answer_value
        );

        $this->assertSame([], app(ChildProfileService::class)->foodList(['No specific food dislikes']));
    }

    public function test_supplements_question_renders_yes_no_multi_options_other_and_optional_details(): void
    {
        $this->seed(QuestionnaireQuestionsSeeder::class);

        $suppQ = QuestionnaireQuestion::where('sort_order', 29)->firstOrFail();
        $this->assertSame('Is your child currently taking any nutritional supplements?', $suppQ->question);

        $newUser = User::factory()->create();
        $response = $this->actingAs($newUser)
            ->get(route('frontend.nutrition.questionnaire', ['plan' => 'pro']))
            ->assertOk();

        $response->assertSee('Is your child currently taking any nutritional supplements?', false)
            ->assertSee('id="suppYesNoRow_'.$suppQ->id.'"', false)
            ->assertSee('id="suppFollowup_'.$suppQ->id.'"', false)
            ->assertSee('If yes, which supplements is your child taking?', false)
            ->assertSee('Multivitamins', false)
            ->assertSee('Vitamin D', false)
            ->assertSee('Vitamin B12', false)
            ->assertSee('Vitamin C', false)
            ->assertSee('Calcium', false)
            ->assertSee('Iron', false)
            ->assertSee('Omega-3 / DHA', false)
            ->assertSee('Protein powder / Health drinks', false)
            ->assertSee('Probiotics / Prebiotics', false)
            ->assertSee('Immunity supplements', false)
            ->assertSee('Brain &amp; memory supplements', false)
            ->assertSee('Ayurvedic / Herbal supplements', false)
            ->assertSee('id="suppOtherWrap_'.$suppQ->id.'"', false)
            ->assertSee('id="suppOtherInput_'.$suppQ->id.'"', false)
            ->assertSee('id="suppDetailsInput_'.$suppQ->id.'"', false)
            ->assertSee('Supplement name, brand and daily dosage', false)
            ->assertSee('id="hidSupp_'.$suppQ->id.'"', false);

        $submitYes = $this->actingAs($newUser)
            ->postJson(route('api.nutrition.questionnaire.submit'), [
                'plan_slug' => 'pro',
                'q_'.$suppQ->id => 'Yes: Vitamin D, Iron, Other: Calcium drops | Details: D3 drops 400 IU daily',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $assessment = ChildAssessment::findOrFail($submitYes->json('assessment_id'));
        $this->assertSame(
            'Yes: Vitamin D, Iron, Other: Calcium drops | Details: D3 drops 400 IU daily',
            $assessment->answers()->where('question_id', $suppQ->id)->first()?->answer_value
        );
    }
}
