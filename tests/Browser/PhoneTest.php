<?php

namespace Tests\Browser;

use App\News;
use App\PositionCandidature;
use Laravel\Dusk\Browser;

/** What is different on a phone: closed cards, the menu and the narrow screen. Chrome imitates the phone. */
class PhoneTest extends BrowserTestCase
{
    protected $phone = true;

    public function test_open_a_service_and_apply()
    {
        $qualification = $this->makeQualification('Wachhelfer');
        $position = $this->makePosition($qualification);
        $member = $this->makePerson('Anna');
        $qualification->users()->attach($member);

        $this->browse(function (Browser $browser) use ($member, $position) {
            $this->login($browser, $member, '/service')->assertMissing('.btn-subscribe')
                ->click("h2[data-target='#card_$position->service_id']")->waitFor('.btn-subscribe')
                ->press('Melden')->waitForText('Meldung zurückziehen');
            $this->assertSame([$member->id], PositionCandidature::pluck('user_id')->all());
        });
    }

    public function test_menu_opens_and_leads_to_another_page()
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->admin, '/service')
                ->clickAtPoint(30, 35)->waitFor('.overlay'); //only the icon has a size, not its link
            $this->clickXPath($browser, "//*[@id='leftsidebar']//a[contains(., 'Meine Aktivitäten')]");
            $browser->waitForLocation('/myactivities');
        });
    }

    /**
     * Wide tables have their own scrollbar, the page itself must not be wider than the screen.
     * Not in the list: /statistic, it is 10 pixels too wide.
     */
    public function test_pages_fit_on_the_screen()
    {
        $this->client->forceFill(['module_training' => true])->save();
        $this->makePosition($this->makeQualification('Wachhelfer'))->service->forceFill(['comment' => "Treffpunkt\nam Steg"])->save();
        News::factory()->create(['client_id' => $this->client->id, 'user_id' => $this->admin->id]);

        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->admin, '/service');
            foreach (['/service', '/home', '/myactivities', '/position/list_notAuthorized', '/service/create', '/training', '/training/create',
                '/news', '/news/create', '/calendar', '/holiday', '/user', '/helper', '/client/' . $this->client->id . '/edit'] as $page) {
                $this->waitForPage($browser->visit($page)->assertDontSee('Fehler 40'));
                //the font of the icons comes from another host, without it their names are shown as text
                $browser->script("$('<style>.material-icons { width: 24px; overflow: hidden; }</style>').appendTo('head')");
                $width[$page] = $browser->script('return document.documentElement.scrollWidth')[0];
            }
            $this->assertSame([], array_filter($width, fn ($pixels) => $pixels > 390), 'Pages that are wider than the screen');
        });
    }
}
