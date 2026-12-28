<?php

namespace Tests\Browser;

use App\News;
use App\Position;
use App\PositionCandidature;
use App\Qualification;
use App\Service;
use App\Tag;
use Carbon\Carbon;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Laravel\Dusk\Browser;

/** The scripts of the most important pages work, for example after an update of the plugins. */
class ImportantPagesTest extends BrowserTestCase
{
    private $client;
    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = $this->makeClient('Testgliederung');
        $this->admin = $this->makePerson('Admin', true);
    }

    /** Fixed names, a random one could contain the name that a test looks for. */
    private function makePerson($name, $isAdmin = false)
    {
        return $this->makeMember($this->client, $isAdmin, ['first_name' => $name, 'name' => 'Test', 'email' => strtolower($name) . '@example.com']);
    }

    private function makeQualification($name)
    {
        $qualification = new Qualification(['name' => $name, 'short' => substr($name, 0, 5)]);
        $qualification->client_id = $this->client->id;
        $qualification->save();

        return $qualification;
    }

    private function makePosition($qualification)
    {
        $service = new Service(['date' => Carbon::tomorrow(), 'comment' => 'Dienst']);
        $service->client_id = $this->client->id;
        $service->save();

        return Position::create(['service_id' => $service->id, 'qualification_id' => $qualification->id, 'requiredposition' => 1]);
    }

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
        [$anna, $bernd] = [$this->makePerson('Anna'), $this->makePerson('Bernd')];
        PositionCandidature::create(['user_id' => $anna->id, 'position_id' => $approved->id]);
        PositionCandidature::create(['user_id' => $bernd->id, 'position_id' => $declined->id]);

        $this->browse(function (Browser $browser) use ($approved, $declined, $anna) {
            $this->login($browser, $this->admin, '/position/list_notAuthorized')->assertSee('Anna')->assertSee('Bernd')
                ->click("tr[positionid='$approved->id'] .btn-authorize")->waitUntilMissingText('Anna')->assertSee('Bernd')
                ->click("tr[positionid='$declined->id'] .btn-deauthorize")->waitUntilMissingText('Bernd');

            $this->assertEquals($anna->id, $approved->fresh()->user_id);
            $this->assertNull($declined->fresh()->user_id);
            $this->assertSame(0, PositionCandidature::count());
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
}
