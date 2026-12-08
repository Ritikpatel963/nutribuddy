<?php

namespace Tests\Feature;

use App\Models\DietSubscription;
use App\Models\Nutrition\Child;
use App\Models\Nutrition\ChildAssessment;
use App\Models\Nutrition\DietDataAccessLog;
use App\Models\Nutrition\DietPlan;
use App\Models\Nutrition\DietPlanItem;
use App\Models\Nutrition\DietPlanMeal;
use App\Models\Nutrition\ParentalConsent;
use App\Models\Nutrition\QuestionnaireAnswer;
use App\Models\Nutrition\QuestionnaireQuestion;
use App\Models\NutritionLead;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DietGovernanceComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Storage::fake('local');
    }

    private function seedNutritionRolesAndUsers(): array
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('view diet chart', 'admin');
        Permission::findOrCreate('manage diet chart', 'admin');
        Permission::findOrCreate('view audit log', 'admin');

        $superRole = Role::findOrCreate('Super Admin', 'admin');
        $superRole->givePermissionTo(['view diet chart', 'manage diet chart', 'view audit log']);

        $nutritionistRole = Role::findOrCreate('Nutritionist', 'admin');
        $nutritionistRole->givePermissionTo(['view diet chart', 'manage diet chart']);

        $superAdmin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'name' => 'Super Admin User']);
        $superAdmin->assignRole($superRole);

        $nutritionistA = User::factory()->create(['role' => 'admin', 'is_active' => true, 'name' => 'Nutritionist Alpha']);
        $nutritionistA->assignRole($nutritionistRole);

        $nutritionistB = User::factory()->create(['role' => 'admin', 'is_active' => true, 'name' => 'Nutritionist Beta']);
        $nutritionistB->assignRole($nutritionistRole);

        return [$superAdmin, $nutritionistA, $nutritionistB];
    }

    public function test_parental_consent_is_validated_and_recorded_on_child_create_questionnaire_and_payment(): void
    {
        $parent = User::factory()->create(['role' => 'customer']);
        $plan = SubscriptionPlan::create([
            'name' => 'Basic',
            'slug' => 'basic',
            'price' => 0,
            'monthly_price' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($parent, 'web');

        // Rendered form without parental_consent checkbox checked must return 422
        $badCreate = $this->postJson(route('child-profile.store'), [
            'name' => 'Rohan',
            'age' => 6,
            'sex' => 'boy',
            'height' => 112,
            'weight' => 19,
            'region' => 'West India (Gujarat)',
            'diet' => 'Pure vegetarian',
            'picky' => 'Slightly picky',
            'consent_form_rendered' => 1,
        ]);
        $badCreate->assertStatus(422)->assertJsonValidationErrors('parental_consent');

        // Accepted parental consent saves timestamp + version + IP
        $okCreate = $this->postJson(route('child-profile.store'), [
            'name' => 'Rohan',
            'age' => 6,
            'sex' => 'boy',
            'height' => 112,
            'weight' => 19,
            'region' => 'West India (Gujarat)',
            'diet' => 'Pure vegetarian',
            'picky' => 'Slightly picky',
            'consent_form_rendered' => 1,
            'parental_consent' => 1,
            'consent_version' => '1.0',
        ]);
        $okCreate->assertOk()->assertJsonPath('success', true);

        $childId = (int) $okCreate->json('child_id');
        $consent = ParentalConsent::where('child_id', $childId)->first();
        $this->assertNotNull($consent);
        $this->assertSame('child_profile', $consent->scope);
        $this->assertSame('1.0', $consent->consent_version);
        $this->assertNotNull($consent->consented_at);

        // Questionnaire submit with rendered consent gate requires consent
        $badQ = $this->postJson(route('api.nutrition.questionnaire.submit'), [
            'plan_slug' => 'basic',
            'cycle' => 'monthly',
            'consent_form_rendered' => 1,
        ]);
        $badQ->assertStatus(422)->assertJsonValidationErrors('parental_consent');

        // Free Diet payment checkout with consent records subscription_payment consent
        $badPay = $this->postJson(route('diet.payment.create'), [
            'plan_slug' => $plan->slug,
            'gateway' => 'cashfree',
            'cycle' => 'monthly',
            'child_id' => $childId,
            'consent_form_rendered' => 1,
        ]);
        $badPay->assertStatus(422)->assertJsonValidationErrors('parental_consent');

        $okPay = $this->postJson(route('diet.payment.create'), [
            'plan_slug' => $plan->slug,
            'gateway' => 'cashfree',
            'cycle' => 'monthly',
            'child_id' => $childId,
            'consent_form_rendered' => 1,
            'parental_consent' => 1,
            'consent_version' => '1.0',
        ]);
        $okPay->assertOk()->assertJsonPath('success', true);
        $this->assertSame(1, ParentalConsent::where('child_id', $childId)->where('scope', 'subscription_payment')->count());
    }

    public function test_nutritionist_access_is_restricted_to_assigned_children_and_logged(): void
    {
        [$superAdmin, $nutritionistA, $nutritionistB] = $this->seedNutritionRolesAndUsers();

        $parentA = User::factory()->create(['role' => 'customer']);
        $parentB = User::factory()->create(['role' => 'customer']);

        $childA = Child::create(['user_id' => $parentA->id, 'name' => 'Assigned Kid', 'sex' => 'boy']);
        $childB = Child::create(['user_id' => $parentB->id, 'name' => 'Unassigned Kid', 'sex' => 'girl']);

        $plan = SubscriptionPlan::create([
            'name' => 'Plus',
            'slug' => 'plus',
            'price' => 999,
            'monthly_price' => 999,
            'is_active' => true,
        ]);

        $subA = DietSubscription::create([
            'user_id' => $parentA->id,
            'child_id' => $childA->id,
            'subscription_plan_id' => $plan->id,
            'model' => 'Plus',
            'status' => 'active',
            'payment_status' => 'paid',
            'amount_paid' => 999,
        ]);
        $subB = DietSubscription::create([
            'user_id' => $parentB->id,
            'child_id' => $childB->id,
            'subscription_plan_id' => $plan->id,
            'model' => 'Plus',
            'status' => 'active',
            'payment_status' => 'paid',
            'amount_paid' => 999,
        ]);

        $leadA = NutritionLead::create([
            'user_id' => $parentA->id,
            'child_id' => $childA->id,
            'diet_subscription_id' => $subA->id,
            'assigned_to' => $nutritionistA->id,
            'status' => 'assigned',
        ]);
        $leadB = NutritionLead::create([
            'user_id' => $parentB->id,
            'child_id' => $childB->id,
            'diet_subscription_id' => $subB->id,
            'assigned_to' => $nutritionistB->id,
            'status' => 'assigned',
        ]);

        $q31 = QuestionnaireQuestion::create([
            'section' => 'Health',
            'model' => '3 Pro',
            'sort_order' => 31,
            'question' => 'Upload blood report',
            'answer_type' => 'File',
            'is_optional' => true,
        ]);

        $assessmentA = ChildAssessment::create(['child_id' => $childA->id, 'model_level' => 'plus']);
        $assessmentB = ChildAssessment::create(['child_id' => $childB->id, 'model_level' => 'plus']);

        $pathA = 'blood_reports/kid-a/report.pdf';
        $pathB = 'blood_reports/kid-b/report.pdf';
        Storage::disk('local')->put($pathA, '%PDF-1.4 kid-a');
        Storage::disk('local')->put($pathB, '%PDF-1.4 kid-b');

        QuestionnaireAnswer::create(['child_assessment_id' => $assessmentA->id, 'question_id' => $q31->id, 'answer_value' => $pathA]);
        QuestionnaireAnswer::create(['child_assessment_id' => $assessmentB->id, 'question_id' => $q31->id, 'answer_value' => $pathB]);

        // Nutritionist A is blocked from Super-Admin lead assignment, Unassigned lead, Unassigned subscription & Unassigned blood report
        $this->actingAs($nutritionistA, 'admin');

        $this->get(route('admin.nutrition.leads.index'))->assertForbidden();
        $this->get(route('admin.nutrition.lead-queue.show', $leadB))->assertForbidden();
        $this->get(route('admin.nutrition.diet-subscriptions.show', $subB->id))->assertForbidden();
        $this->get(route('admin.nutrition.blood-report.download', $assessmentB))->assertForbidden();

        // Data table omits unassigned child
        $tableRes = $this->getJson(route('admin.nutrition.diet-subscriptions.data'));
        $tableRes->assertOk();
        $ids = collect($tableRes->json('data'))->pluck('id')->all();
        $this->assertContains($subA->id, $ids);
        $this->assertNotContains($subB->id, $ids);

        // Nutritionist A CAN access assigned child's lead, diet subscription, and blood report -> logged in diet_data_access_logs
        $this->get(route('admin.nutrition.lead-queue.show', $leadA))->assertOk();
        $this->get(route('admin.nutrition.diet-subscriptions.show', $subA->id))->assertOk();
        $this->get(route('admin.nutrition.blood-report.download', $assessmentA))->assertOk();

        $this->assertSame(1, DietDataAccessLog::where('actor_id', $nutritionistA->id)->where('action', 'viewed_lead_review')->where('child_id', $childA->id)->count());
        $this->assertSame(1, DietDataAccessLog::where('actor_id', $nutritionistA->id)->where('action', 'viewed_diet_subscription')->where('child_id', $childA->id)->count());
        $this->assertSame(1, DietDataAccessLog::where('actor_id', $nutritionistA->id)->where('action', 'downloaded_blood_report')->where('child_id', $childA->id)->count());

        // Super Admin can view Diet Data Access Log UI
        $this->actingAs($superAdmin, 'admin');
        $logRes = $this->get(route('admin.system.audit-log.diet-access'));
        $logRes->assertOk()
            ->assertSee('viewed_lead_review')
            ->assertSee('downloaded_blood_report');
    }

    public function test_parent_can_export_and_delete_child_data_while_retaining_gst_subscription_billing(): void
    {
        $parent = User::factory()->create(['role' => 'customer', 'name' => 'Parent Export']);
        $child = Child::create([
            'user_id' => $parent->id,
            'name' => 'Ananya',
            'dob' => '2020-05-10',
            'sex' => 'girl',
        ]);

        ParentalConsent::create([
            'user_id' => $parent->id,
            'child_id' => $child->id,
            'scope' => 'questionnaire',
            'consent_version' => '1.0',
            'consent_text' => 'I consent',
            'consented_at' => now(),
        ]);

        $plan = SubscriptionPlan::create([
            'name' => 'Pro',
            'slug' => 'pro',
            'price' => 1499,
            'monthly_price' => 1499,
            'is_active' => true,
        ]);

        $sub = DietSubscription::create([
            'user_id' => $parent->id,
            'child_id' => $child->id,
            'subscription_plan_id' => $plan->id,
            'model' => 'Pro (Monthly)',
            'status' => 'active',
            'payment_status' => 'paid',
            'amount_paid' => 1499,
            'starts_at' => now(),
            'expires_at' => now()->addDays(30),
        ]);

        NutritionLead::create([
            'user_id' => $parent->id,
            'child_id' => $child->id,
            'diet_subscription_id' => $sub->id,
            'status' => 'approved',
        ]);

        $q31 = QuestionnaireQuestion::create([
            'section' => 'Health',
            'model' => '3 Pro',
            'sort_order' => 31,
            'question' => 'Upload blood report',
            'answer_type' => 'File',
            'is_optional' => true,
        ]);

        $assessment = ChildAssessment::create(['child_id' => $child->id, 'model_level' => 'pro']);
        $reportPath = 'blood_reports/ananya/lab.pdf';
        Storage::disk('local')->put($reportPath, '%PDF-1.4 ananya-lab');
        QuestionnaireAnswer::create([
            'child_assessment_id' => $assessment->id,
            'question_id' => $q31->id,
            'answer_value' => $reportPath,
        ]);

        $dietPlan = DietPlan::create([
            'child_assessment_id' => $assessment->id,
            'version' => 1,
            'status' => 'active',
            'review_status' => 'approved',
            'plan_data' => ['daily_nutrients' => []],
        ]);

        $foodId = DB::table('foods')->insertGetId([
            'dish_id' => 'FOOD-GOV-'.uniqid(),
            'dish_name' => 'Sprouts Chilla',
            'slot' => 'breakfast',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $meal = DietPlanMeal::create([
            'diet_plan_id' => $dietPlan->id,
            'meal_slot' => 'breakfast',
            'day_index' => 0,
            'sort_order' => 1,
        ]);
        DietPlanItem::create([
            'diet_plan_meal_id' => $meal->id,
            'food_id' => $foodId,
            'portion_size' => '1 chilla',
        ]);

        $foodId = DB::table('foods')->insertGetId([
            'dish_id' => 'FOOD-001',
            'dish_name' => 'Sprouts Chilla',
            'slot' => 'breakfast',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $meal = DietPlanMeal::create([
            'diet_plan_id' => $dietPlan->id,
            'meal_slot' => 'breakfast',
            'day_index' => 0,
            'sort_order' => 1,
        ]);
        DietPlanItem::create([
            'diet_plan_meal_id' => $meal->id,
            'food_id' => $foodId,
            'portion_size' => '1 chilla',
        ]);

        $this->actingAs($parent, 'web');

        // Parent views profile (logs access + displays consent version/timestamp & privacy actions)
        $profileRes = $this->get(route('child-profile', ['child_id' => $child->id]));
        $profileRes->assertOk()
            ->assertSee('Download Health Data')
            ->assertSee('Request Data Deletion')
            ->assertSee('v1.0');

        // Parent exports ZIP/JSON archive & event is logged
        $exportRes = $this->get(route('child-profile.export', $child->id));
        $exportRes->assertOk();
        $this->assertStringContainsString('attachment', (string) $exportRes->headers->get('content-disposition'));
        $this->assertSame(1, DietDataAccessLog::where('action', 'exported_child_data')->where('child_id', $child->id)->count());

        // Deletion requires confirmation checkbox
        $this->post(route('child-profile.delete', $child->id), [])->assertSessionHasErrors('confirm_deletion');

        // Confirmed deletion erases clinical/health data & local file while preserving financial DietSubscription
        $delRes = $this->post(route('child-profile.delete', $child->id), [
            'confirm_deletion' => '1',
            'reason' => 'Parent privacy request',
        ]);
        $delRes->assertRedirect(route('child-profile'));

        $this->assertDatabaseMissing('children', ['id' => $child->id]);
        $this->assertDatabaseMissing('child_assessments', ['id' => $assessment->id]);
        $this->assertDatabaseMissing('nutrition_leads', ['child_id' => $child->id]);
        Storage::disk('local')->assertMissing($reportPath);

        // Financial subscription record preserved with child_id detached
        $sub->refresh();
        $this->assertNull($sub->child_id);
        $this->assertSame('cancelled', $sub->status);
        $this->assertSame(1499.0, (float) $sub->amount_paid);

        $this->assertDatabaseHas('child_data_deletion_requests', [
            'user_id' => $parent->id,
            'child_name_snapshot' => 'Ananya',
            'status' => 'completed',
        ]);
        $this->assertSame(1, DietDataAccessLog::where('action', 'deleted_child_data')->where('parent_user_id', $parent->id)->count());
    }
}
