<?php

namespace Tests\Browser;

use App\News;
use App\PositionCandidature;
use App\Service;
use App\Tag;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Laravel\Dusk\Browser;

/** The scripts of the most important pages work, for example after an update of the plugins. */
class ImportantPagesTest extends BrowserTestCase
{
    public function test_login()
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/login')
                ->type('email', $this->admin->email)->type('password', 'wrong')->press('Anmelden')
                ->waitForText('Passwort ist falsch')
                ->type('password', 'password')->press('Anmelden')
                ->waitForLocation('/service')->waitForText('Aktuell keine Dienste');
        });
    }

    public function test_apply_for_a_position_and_withdraw()
    {
        $qualification = $this->makeQualification('Wachhelfer');
        $this->makePosition($qualification);
        $member = $this->makePerson('Anna');
        $qualification->users()->attach($member);

        $this->browse(function (Browser $browser) use ($member) {
            $this->login($browser, $member, '/service')->press('Melden')->waitForText('Meldung zurückziehen');
            $this->assertSame([$member->id], PositionCandidature::pluck('user_id')->all());

            $browser->press('Meldung zurückziehen')->waitUntilMissingText('Meldung zurückziehen')->assertSee('Melden');
            $this->assertSame(0, PositionCandidature::count());
        });
    }

    public function test_approve_and_decline_candidates()
    {
        $qualification = $this->makeQualification('Wachhelfer');
        [$approved, $declined] = [$this->makePosition($qualification), $this->makePosition($qualification)];
        [$anna, $bernd, $clara] = [$this->makePerson('Anna'), $this->makePerson('Bernd'), $this->makePerson('Clara')];
        PositionCandidature::create(['user_id' => $anna->id, 'position_id' => $approved->id]);
        PositionCandidature::create(['user_id' => $bernd->id, 'position_id' => $declined->id]);
        $other = PositionCandidature::create(['user_id' => $clara->id, 'position_id' => $declined->id]);

        $this->browse(function (Browser $browser) use ($approved, $declined, $anna, $other) {
            $this->login($browser, $this->admin, '/position/list_notAuthorized')->assertSee('Anna')->assertSee('Bernd')
                ->click("tr[positionid='$approved->id'] .btn-authorize")->waitUntilMissingText('Anna')->assertSee('Bernd')
                ->click("tr[positionid='$declined->id'] .btn-deauthorize")->waitUntilMissingText('Bernd')->assertSee('Clara');

            $this->assertEquals($anna->id, $approved->fresh()->user_id);
            $this->assertNull($declined->fresh()->user_id);
            $this->assertSame([$other->id], PositionCandidature::pluck('id')->all());
        });
    }

    public function test_create_a_service_with_two_positions()
    {
        $this->makeQualification('Bootsführer');
        $this->makeQualification('Wachhelfer');

        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->admin, '/service/create');
            $day = $this->chooseDateInNextMonth($browser);
            $browser->press('Position Hinzufügen')->press('Position Hinzufügen');
            $this->choose($browser, "(//select[@name='qualification[]'])[2]", 'Wachhelfer');
            $browser->press('Speichern')->waitForText('Neuen Dienst erfolgreich angelegt');

            $service = Service::firstOrFail();
            $this->assertEquals([$day->setTime(10, 0), $day->setTime(19, 0)], [$service->date, $service->dateEnd]);
            $this->assertSame(['Bootsführer', 'Wachhelfer'], $service->positions->pluck('qualification.name')->all());
        });
    }

    public function test_change_the_start_of_the_season()
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser, $this->admin, "/client/{$this->client->id}/edit")->assertInputValue('seasonStart', '01.01')
                ->type('seasonStart', '01.03')->assertInputValue('seasonStart', '01.03')->press('Speichern')->waitForText('gespeichert!');

            $this->assertSame('01.03', $this->client->fresh()->seasonStart->format('d.m'));
        });
    }

    /** By script, because the order of day and month when typing depends on the language of the browser. */
    private function chooseDateInNextMonth(Browser $browser)
    {
        $day = today()->toImmutable()->addMonthNoOverflow()->setDay(15);
        $browser->script("var field = document.getElementById('date-start');
            field.value = '{$day->format('Y-m-d')}T10:00';
            field.dispatchEvent(new Event('change', {bubbles: true}));");

        return $day;
    }

    public function test_editor_of_the_news_loads_and_saves_formatted_text()
    {
        $news = News::factory()->create(['client_id' => $this->client->id, 'user_id' => $this->admin->id, 'content' => '<p>Alter <strong>Text</strong></p>']);

        $this->browse(function (Browser $browser) use ($news) {
            //every step waits for the result of the last one, otherwise a fast computer types before the editor is ready
            $content = 'window.tinymce && tinymce.activeEditor && tinymce.activeEditor.initialized && tinymce.activeEditor.getContent()';
            $this->login($browser, $this->admin, "/news/$news->id/edit")
                ->waitUntil("$content == '<p>Alter <strong>Text</strong></p>'")
                ->withinFrame('.tox-edit-area iframe', function (Browser $editor) {
                    $body = $editor->driver->findElement(WebDriverBy::tagName('body'));
                    $body->click();
                    $body->sendKeys([WebDriverKeys::CONTROL, 'a']);
                    $body->sendKeys('Neuer Text');
                })
                ->waitUntil("$content == '<p>Neuer Text</p>'")
                ->withinFrame('.tox-edit-area iframe', function (Browser $editor) {
                    $editor->driver->findElement(WebDriverBy::tagName('body'))->sendKeys([WebDriverKeys::CONTROL, 'a']);
                })
                ->click('[data-mce-name="bold"]')->waitUntil("$content == '<p><strong>Neuer Text</strong></p>'")
                ->press('Speichern')->waitForLocation('/news')
                ->waitForTextIn('strong', 'Neuer Text');

            $this->assertSame('<p><strong>Neuer Text</strong></p>', $news->fresh()->content);
        });
    }

    public function test_search_and_filter_the_list_of_users()
    {
        $tag = new Tag(['name' => 'Jugend', 'color' => 'bg-teal', 'sortorder' => 0, 'internal' => false]);
        $tag->client_id = $this->client->id;
        $tag->save();
        $this->makePerson('Bernd');
        $this->makePerson('Anna')->client_user()->first()->syncTags([$tag->id]);

        $this->browse(function (Browser $browser) {
            $search = '.fixed-table-toolbar input[type=search]';
            $this->login($browser, $this->admin, '/user')->waitForText('Anna')->assertSee('Bernd')
                ->type($search, 'Bernd')->waitUntilMissingText('Anna')->assertSee('Bernd')
                ->clear($search)->keys($search, '{backspace}')->waitForText('Anna');

            $this->choose($browser, "//select[@name='tags[]']", 'Jugend');
            $browser->press('Filtern')->waitForLink('Zurücksetzen')->waitUntilMissingText('Bernd')->assertSee('Anna');
        });
    }

    public function test_block_a_member_and_lift_the_block()
    {
        $anna = $this->makePerson('Anna');

        $this->browse(function (Browser $browser) use ($anna) {
            $this->login($browser, $this->admin, '/user')->waitForText('Anna')
                ->click(".btn-remove[data-kind='block'][data-id='$anna->id']")->waitForText('hat keinen Zugriff mehr')->pause(500)
                ->type('reason', 'Ausgetreten');
            $this->clickXPath($browser, "//*[@id='removeModal']//button[@type='submit' and @data-kind='block']");
            $browser->waitForText('Gesperrte Benutzer (1)');
            $this->assertFalse($anna->isApprovedMemberOfClient($this->client->id));

            $browser->click('#blocked-users summary')->waitForText('Sperre aufheben');
            $this->clickXPath($browser, "//*[@id='blocked-users']//button");
            $browser->waitUntilMissing('#blocked-users');
            $this->assertTrue($anna->isApprovedMemberOfClient($this->client->id));
        });
    }

    public function test_question_before_a_user_is_removed()
    {
        $anna = $this->makePerson('Anna');
        $position = $this->makePosition($this->makeQualification('Wachhelfer'));
        $position->forceFill(['user_id' => $anna->id])->save();

        $this->browse(function (Browser $browser) use ($anna, $position) {
            $this->login($browser, $this->admin, '/user')->waitForText('Anna')
                ->click(".btn-remove[data-kind='remove'][data-id='$anna->id']")->waitForText('Das Konto bleibt')->pause(500)
                ->assertSeeIn('#removeModal a[href$="/service/' . $position->service_id . '/edit"]', 'Wachhelfer')
                ->press('Abbrechen')->waitUntilMissingText('Das Konto bleibt')->assertSee('Anna')
                ->click(".btn-remove[data-kind='remove'][data-id='$anna->id']")->waitForText('Das Konto bleibt')->pause(500);
            $this->clickXPath($browser, "//*[@id='removeModal']//button[@type='submit' and @data-kind='remove']");
            $browser->waitUntilMissingText('Anna');
            $this->assertNotNull($anna->fresh());
            $this->assertNull($anna->fresh()->clientUserOf($this->client->id));
        });
    }

    public function test_page_stays_in_place_when_the_last_helper_is_selected()
    {
        foreach (range(1, 30) as $number) {
            $this->makePerson("Helfer$number");
        }

        $this->browse(function (Browser $browser) {
            $last = '#helper-open-table tbody tr:last-child';
            $this->login($browser, $this->admin, '/helper')
                ->script("document.querySelector('$last label').scrollIntoView({block: 'center', behavior: 'instant'});");
            $before = $browser->script('return Math.round(window.scrollY);')[0];
            $browser->click("$last label")->assertChecked("$last input[type=checkbox]");

            $this->assertEquals($before, $browser->script('return Math.round(window.scrollY);')[0]);
        });
    }
}
