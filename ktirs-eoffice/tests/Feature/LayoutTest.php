<?php

namespace Tests\Feature;

use App\Support\Breadcrumbs;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * The screens in the style of the earlier KTIRS-DAS system: the person's card in the sidebar, a trail and a large
 * title on every page, and the dashboard's banner, figures and quick actions.
 */
class LayoutTest extends DocumentTestCase
{
    public function test_the_sidebar_shows_who_is_signed_in_and_what_their_work_covers(): void
    {
        $this->actingAs($this->staffA)->get(route('inbox.index'))->assertOk()
            ->assertSee($this->staffA->name)->assertSee($this->staffA->scopeLabel())->assertSee('Sign out')
            ->assertSee('Welcome back,')->assertSee('aria-label="Breadcrumb"', false);
        $this->assertSame('Whole Service', $this->ec->scopeLabel());
    }

    public function test_the_dashboard_has_the_banner_figures_and_quick_actions(): void
    {
        $this->actingAs($this->staffA)->get(route('dashboard'))->assertOk()
            ->assertSee('Your role')->assertSee('Today')->assertSee('Quick actions')->assertSee('New memo')
            ->assertSee('Awaiting my action')->assertSee('Over 3 working days')
            ->assertDontSee('aria-label="Breadcrumb"', false);
    }

    public function test_breadcrumbs_come_from_the_route(): void
    {
        $this->assertSame([], Breadcrumbs::for('dashboard'));
        $this->assertSame([['label' => 'Inbox', 'url' => null]], Breadcrumbs::for('inbox.index'));

        $crumbs = Breadcrumbs::for('hr.id-cards.show');
        $this->assertSame(['Human Resources', 'ID cards'], array_column($crumbs, 'label'));
        $this->assertSame([route('hr.dashboard'), route('hr.id-cards.index')], array_column($crumbs, 'url'));
        $this->assertSame(['Tax audit'], array_column(Breadcrumbs::for('tax-audit.audits.create'), 'label'));
    }

    public function test_the_sign_in_page_is_in_the_split_style(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Staff sign in')->assertSee('Secured access portal')->assertSee('Katsina State Government');
    }
}
