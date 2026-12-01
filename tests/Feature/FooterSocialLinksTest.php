<?php

namespace Tests\Feature;

use App\Filament\Resources\Layouts\Pages\EditLayout;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Layout;
use App\Models\User;
use Database\Seeders\LanguageSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Tests\TestCase;

class FooterSocialLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_save_and_clear_a_social_url_in_layouts(): void
    {
        $this->seed(LanguageSeeder::class);
        $admin = User::factory()->create(['login' => 'layouts-admin', 'is_admin' => true]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('adminpannel'));
        $layout = Layout::where('slug', 'footer_telegram')->sole();

        $form = Livewire::test(EditLayout::class, ['record' => $layout->getRouteKey()]);
        $form->fillForm(['link' => '/invalid'])
            ->call('save')
            ->assertHasFormErrors(['link' => 'url']);
        $form->fillForm(['link' => 'https://t.me/example'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('https://t.me/example', $layout->fresh()->link);

        $form->fillForm(['link' => null])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull($layout->fresh()->link);
    }

    public function test_only_configured_http_links_are_shared_with_the_footer(): void
    {
        $this->seed(LanguageSeeder::class);
        $request = Request::create('/');
        $request->setLaravelSession($this->app['session.store']);
        $middleware = $this->app->make(HandleInertiaRequests::class);

        $this->assertSame([], $middleware->share($request)['footerSocialLinks']);

        Layout::where('slug', 'footer_telegram')->sole()->update(['link' => 'https://t.me/example']);
        Layout::where('slug', 'footer_facebook')->sole()->update(['link' => 'javascript:alert(1)']);

        $this->assertSame(
            ['telegram' => 'https://t.me/example'],
            $middleware->share($request)['footerSocialLinks'],
        );

        Layout::where('slug', 'footer_telegram')->sole()->update(['link' => null]);

        $this->assertSame([], $middleware->share($request)['footerSocialLinks']);
    }
}
