<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PrivacyPolicyControllerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guest_can_view_software_privacy_policy_with_distinct_content(): void
    {
        $response = $this->get(route('privacy-policy.software'));

        $response->assertViewIs('legal.privacy-software');
        $response->assertSee('Software Privacy Policy');
        $response->assertSee('Web Software &amp; Portal', false);
        $response->assertSee('Cookies &amp; Browser Local Storage', false);
        $response->assertSee('href="'.route('privacy-policy.app').'"', false);
        $response->assertDontSee('Google Firebase Cloud Messaging (FCM)');
    }

    public function test_guest_can_view_app_privacy_policy_with_distinct_content(): void
    {
        $response = $this->get(route('privacy-policy.app'));

        $response->assertViewIs('legal.privacy-app');
        $response->assertSee('Mobile App Privacy Policy');
        $response->assertSee('Mobile Application (Android &amp; iOS)', false);
        $response->assertSee('Google Firebase Cloud Messaging (FCM)');
        $response->assertSee('How to Request Account or Data Deletion');
        $response->assertSee('href="'.route('privacy-policy.software').'"', false);
        $response->assertDontSee('XSRF-TOKEN Cookie');
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function privacyPolicyRoutes(): array
    {
        return [
            'software policy' => ['privacy-policy.software', 'Software Privacy Policy'],
            'app policy' => ['privacy-policy.app', 'Mobile App Privacy Policy'],
        ];
    }

    #[DataProvider('privacyPolicyRoutes')]
    public function test_authenticated_user_can_access_privacy_policy_pages(
        string $routeName,
        string $expectedHeading
    ): void {
        $role = Role::firstOrCreate(['slug' => 'agent'], ['name' => 'Agent', 'status' => 'active']);
        $user = User::factory()->create();
        $user->roles()->attach($role->id);

        $response = $this->actingAs($user)->get(route($routeName));

        $response->assertOk();
        $response->assertSee($expectedHeading);
    }

    public function test_society_branding_and_escaped_settings_render_on_policy_pages(): void
    {
        Setting::set('society.name', 'Pristine Test & <script> Society', 'string', 'society');
        Setting::set('society.short_name', 'PTST', 'string', 'society');
        Setting::set('society.registration_number', 'MSCS/TEST/99', 'string', 'society');
        Setting::set('society.email', 'privacy@example.org', 'string', 'society');
        Setting::set('society.phone', '+91 90000 00000', 'string', 'society');
        Setting::set('society.address', 'Main Road, Kochi', 'string', 'society');

        $response = $this->get(route('privacy-policy.software'));

        $response->assertSee('Pristine Test &amp; &lt;script&gt; Society', false);
        $response->assertDontSee('<script> Society', false);
        $response->assertSee('PTST');
        $response->assertSee('MSCS/TEST/99');
        $response->assertSee('privacy@example.org');
        $response->assertSee('+91 90000 00000');
        $response->assertSee('Main Road, Kochi');
    }

    public function test_placeholder_mail_config_falls_back_to_society_contact_email(): void
    {
        Setting::set('society.email', '', 'string', 'society');
        config(['mail.from.address' => 'hello@example.com']);

        $response = $this->get(route('privacy-policy.app'));

        $response->assertSee('contact@paamcos.in');
        $response->assertDontSee('hello@example.com');
    }

    public function test_all_login_pages_display_links_to_both_privacy_policies(): void
    {
        $branch = Branch::create([
            'name' => 'Policy Link Test Branch',
            'code' => 'PL-'.strtoupper(substr(uniqid(), -5)),
            'email' => 'policy.branch@example.org',
            'is_active' => true,
        ]);

        $loginUrls = [
            route('superadmin.login'),
            route('agent.login'),
            route('branch.login', ['code' => $branch->code]),
        ];

        $softwareUrl = route('privacy-policy.software');
        $appUrl = route('privacy-policy.app');

        foreach ($loginUrls as $url) {
            $response = $this->get($url);

            $response->assertSee('href="'.$softwareUrl.'"', false);
            $response->assertSee('href="'.$appUrl.'"', false);
            $response->assertSee('Software Privacy Policy');
            $response->assertSee('App Privacy Policy');
        }
    }
}
