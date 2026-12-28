<?php

namespace Tests\Browser;

use App\Position;
use App\Qualification;
use App\Service;
use App\User;
use Carbon\Carbon;
use Closure;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Laravel\Dusk\TestCase;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\CreatesApplication;
use Tests\Feature\Concerns\UsesClients;

/** Starts a web server and Chrome. Every test fails if a page has a JavaScript error. */
abstract class BrowserTestCase extends TestCase
{
    use CreatesApplication, DatabaseTruncation, UsesClients {
        UsesClients::setUp as private setUpClients;
        UsesClients::tearDown as private tearDownClients;
    }

    protected $phone = false;
    protected $client;
    protected $admin;

    private static $processes = [];
    private static $serverUrl;
    private static $driverUrl;

    #[BeforeClass]
    public static function startServers(): void
    {
        $root = dirname(__DIR__, 2);
        self::$serverUrl = 'http://127.0.0.1:' . self::start(
            fn ($port) => [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$root/public", "$root/server.php"],
            ['PHP_CLI_SERVER_WORKERS' => '4'] + array_filter($_ENV, 'is_string')
        );

        //the runners of GitHub set CHROMEWEBDRIVER to the folder of the driver
        $folder = getenv('CHROMEWEBDRIVER');
        $driver = $folder ? "$folder/chromedriver" : (new ExecutableFinder)->find('chromedriver');
        if (!$driver) {
            throw new RuntimeException('chromedriver not found, see README.md');
        }
        self::$driverUrl = 'http://127.0.0.1:' . self::start(fn ($port) => [$driver, "--port=$port"]);
    }

    #[AfterClass]
    public static function stopServers(): void
    {
        foreach (self::$processes as $process) {
            $process->stop(5, 2); //SIGINT, only this one also ends the workers of the PHP server
        }
        self::$processes = [];
    }

    /** Runs a command that listens on a free port, returns the port. */
    private static function start(Closure $command, array $env = []): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $process = new Process($command($port), dirname(__DIR__, 2), $env, null, null);
        $process->disableOutput();
        $process->start();
        self::$processes[] = $process;
        retry(100, fn () => @fsockopen('127.0.0.1', $port) ?: throw new RuntimeException($process->getCommandLine() . ' did not start'), 100);

        return $port;
    }

    protected function setUp(): void
    {
        $this->setUpClients();
        Browser::$waitSeconds = 15; //enough for a slow computer
        Browser::$ignoreConsoleMessages = ['net::ERR_NAME_NOT_RESOLVED']; //other hosts, see driver()
        $this->client = $this->makeClient('Testgliederung');
        $this->admin = $this->makePerson('Admin', true);
    }

    /** Fixed names, a random one could contain the name that a test looks for. */
    protected function makePerson($name, $isAdmin = false)
    {
        return $this->makeMember($this->client, $isAdmin, ['first_name' => $name, 'name' => 'Test', 'email' => strtolower($name) . '@example.com']);
    }

    protected function makeQualification($name)
    {
        $qualification = new Qualification(['name' => $name, 'short' => substr($name, 0, 5)]);
        $qualification->client_id = $this->client->id;
        $qualification->save();

        return $qualification;
    }

    protected function makePosition($qualification)
    {
        $service = new Service(['date' => Carbon::tomorrow(), 'comment' => 'Dienst']);
        $service->client_id = $this->client->id;
        $service->save();

        return Position::create(['service_id' => $service->id, 'qualification_id' => $qualification->id, 'requiredposition' => 1]);
    }

    protected function tearDown(): void
    {
        static::closeAll(); //the next test starts without cookies and cache
        $this->tearDownClients();
    }

    protected function baseUrl()
    {
        return self::$serverUrl;
    }

    protected function driver()
    {
        $options = (new ChromeOptions)->addArguments([
            '--headless=new', '--window-size=1600,1000', '--disable-search-engine-choice-screen',
            '--host-resolver-rules=MAP * ~NOTFOUND , EXCLUDE 127.0.0.1', //the tests do not need the internet
        ]);
        if ($this->phone) {
            $options->setExperimentalOption('mobileEmulation', [
                'deviceMetrics' => ['width' => 390, 'height' => 844, 'pixelRatio' => 1.0, 'mobile' => true, 'touch' => true],
            ]);
            //the application closes the cards for phones. Not as mobileEmulation: that does not reach the service worker
            $options->addArguments(['--user-agent=Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36']);
        }

        return RemoteWebDriver::create(self::$driverUrl, DesiredCapabilities::chrome()->setCapability(ChromeOptions::CAPABILITY, $options));
    }

    public function browse(Closure $callback)
    {
        parent::browse(function (Browser $browser) use ($callback) {
            $callback($browser);
            $this->assertNoErrors($browser);
        });
    }

    /** Uncaught JavaScript errors and own files that are missing, on all pages of the test. */
    private function assertNoErrors(Browser $browser)
    {
        $file = Browser::$storeConsoleLogAt . '/' . $this->getCallerName() . '-0.log';
        @unlink($file);
        $browser->storeConsoleLog(basename($file, '.log'));

        $errors = collect(is_file($file) ? json_decode(file_get_contents($file), true) : [])
            ->where('level', 'SEVERE')->pluck('message')->all();
        $this->assertSame([], $errors, 'Errors in the console of the browser');
    }

    /** Opens a page as this user, by the form of the login. */
    protected function login(Browser $browser, User $user, $path)
    {
        $browser->visit($path)->type('email', $user->email)->type('password', 'password')
            ->press('Anmelden')->waitForLocation($path);

        return $this->waitForPage($browser);
    }

    /** The scripts of the page remove "Bitte warten..." when they are ready. */
    protected function waitForPage(Browser $browser)
    {
        return $browser->waitUntil("document.readyState == 'complete'")->waitUntilMissing('.page-loader-wrapper');
    }

    /** Chooses an entry of a <select> with the list that bootstrap-select shows instead. */
    protected function choose(Browser $browser, $select, $text)
    {
        $this->clickXPath($browser, "$select/following-sibling::button");
        $this->clickXPath($browser, "$select/..//*[@role='option'][contains(., '$text')]");
    }

    /** Waits for the element, clickAtXPath() alone does not. */
    protected function clickXPath(Browser $browser, $xpath)
    {
        $browser->waitUsing(null, 100, fn () => collect($browser->driver->findElements(WebDriverBy::xpath($xpath)))
            ->contains(fn ($element) => $element->isDisplayed()), "Waited %s seconds for $xpath")->clickAtXPath($xpath);
    }
}
