<?php
/**
 * @author     Laurent Jouanneau
 * @copyright  2026 Laurent Jouanneau
 *
 * @see        https://www.jelix.org
 * @licence    GNU Lesser General Public Licence see LICENCE file or http://www.gnu.org/licenses/lgpl.html
 */
namespace Testapp\Tests;


use jAppInstance as AppInstance;
use Jelix\Installer\WarmUp\FilePlace;
use Jelix\Installer\WarmUp\WarmUpLauncherInterface;

class WarmupForHello implements WarmUpLauncherInterface
{
    /**
     * @var AppInstance
     */
    protected $app;

    public function __construct(AppInstance $app)
    {
        $this->app = $app;
    }

    public function getLaunchSteps()
    {
        return WarmUpLauncherInterface::STEP_POSTINSTALL;
    }

    public function launch(array $modulesList, int $step): void
    {
        file_put_contents($this->app->varLibPath.'warmupHello.txt', 'Hello World!');
    }

    public function doesItSupportFile(FilePlace $file) : bool
    {
        return false;
    }

    public function launchOnFile(FilePlace $file) : void
    {
    }
}