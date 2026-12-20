<?php

/**
 * @author      Laurent Jouanneau
 * @copyright   2023-2026 Laurent Jouanneau
 *
 * @see         https://www.jelix.org
 *
 * @licence     GNU Lesser General Public Licence see LICENCE file or http://www.gnu.org/licenses/lgpl.html
 */

namespace Jelix\Installer\WarmUp;

use jAppInstance as AppInstance;
use Jelix\Core\Config\ConfigurationWarmUp;
use Jelix\Core\Infos\FrameworkInfos;
use Jelix\DaoUtils\DaoWarmup;
use Jelix\Event\EventWarmup;
use Jelix\FileUtilities\Directory;
use Jelix\Forms\Compiler\FormsWarmup;
use Jelix\Locale\LocaleWarmUp;
use Jelix\PhpDI\ContainerWarmUp;
use Jelix\Routing\UrlMapping\UrlMapWarmup;
use Jelix\Template\TemplateWarmup;

/**
 * @internal
 */
class WarmUp
{
    /**
     * @var WarmUpLauncherInterface[]
     */
    protected $warmUpLaunchers = array();

    /**
     * @var AppInstance
     */
    protected $app;

    public function __construct(AppInstance $app, FrameworkInfos $frameworkInfos)
    {
        $this->app = $app;

        $buildPath = $app->varLibPath;
        if (!file_exists($buildPath)) {
            Directory::create($buildPath);
        }

        $this->warmUpLaunchers[] = new ConfigurationWarmUp($app, $frameworkInfos);
        $this->warmUpLaunchers[] = new LocaleWarmUp($app);
        $this->warmUpLaunchers[] = new EventWarmup($app);
        $this->warmUpLaunchers[] = new UrlMapWarmup($app, $frameworkInfos);
        $this->warmUpLaunchers[] = new FormsWarmup($app);
        $this->warmUpLaunchers[] = new TemplateWarmup($app);
        $this->warmUpLaunchers[] = new DaoWarmup($app);
        $this->warmUpLaunchers[] = new ContainerWarmUp($app);

        $customLaunchers = $frameworkInfos->getWarmUpLauncherClasses();
        foreach ($customLaunchers as $launcherClass) {
            $this->warmUpLaunchers[] = new $launcherClass($app);
        }
    }

    /**
     * Launch warmup components that are belonged to the corresponding step.
     *
     * @param array $modulesList list of modules to process
     * @param int   $step        one of WarmUpLauncherInterface::STEP_ const
     */
    public function launch(array $modulesList, int $step)
    {
        foreach ($this->warmUpLaunchers as $warmUpLauncher) {
            if ($warmUpLauncher->getLaunchSteps() & $step) {
                $warmUpLauncher->launch($modulesList, $step);
            }
        }
    }

    /**
     * @param string $file full path of the file to process
     *
     * @return bool
     */
    public function launchForFile($file)
    {
        $filePlace = $this->getFilePlace($file);
        if (!$filePlace) {
            // echo "place not found\n";
            return false;
        }

        $launcher = null;
        foreach ($this->warmUpLaunchers as $warmUpLauncher) {
            if ($warmUpLauncher->doesItSupportFile($filePlace)) {
                $launcher = $warmUpLauncher;

                // echo get_class($warmUpLauncher)." is launched on given file\n";
                break;
            }
            // echo get_class($warmUpLauncher)." dont support file\n";
        }

        if (!$launcher) {
            // echo "launcher not found\n";
            return false;
        }

        $launcher->launchOnFile($filePlace);

        return true;
    }

    protected function getFilePlace($file)
    {
        $varPath = $this->app->varPath;
        if (str_starts_with($file, $varPath.'overloads/')) {
            if (preg_match('!^'.$varPath.'overloads/([^/]+)/(.+)!', $file, $m)) {
                return new FilePlace($file, FilePlaceEnum::VarOverloads, $m[1], $m[2]);
            }

            return null;
        }

        if (str_starts_with($file, $varPath)) {
            return new FilePlace($file, FilePlaceEnum::Var, '', ltrim(str_replace($varPath, '', $file), '/'));
        }

        $appPath = $this->app->appPath;
        if (str_starts_with($file, $appPath.'app/overloads/')) {
            if (preg_match('!^'.$appPath.'app/overloads/([^/]+)/(.+)!', $file, $m)) {
                return new FilePlace($file, FilePlaceEnum::AppOverloads, $m[1], $m[2]);
            }

            return null;
        }

        if (str_starts_with($file, $appPath.'app/')) {
            return new FilePlace($file, FilePlaceEnum::App, '', str_replace($appPath.'app/', '', $file));
        }

        foreach ($this->app->getEnabledModulesPaths() as $module => $path) {
            if (str_starts_with($file, $path)) {
                return new FilePlace($file, FilePlaceEnum::Module, $module, ltrim(str_replace($path, '', $file), '/'));
            }
        }

        return null;
    }
}
