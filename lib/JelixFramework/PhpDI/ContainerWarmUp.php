<?php

/**
 * @author      Laurent Jouanneau
 * @copyright   2026 Laurent Jouanneau
 *
 * @see      https://www.jelix.org
 *
 * @licence  http://www.gnu.org/licenses/lgpl.html GNU Lesser General Public Licence, see LICENCE file
 */

namespace Jelix\PhpDI;

use DI\ContainerBuilder;
use jAppInstance as AppInstance;
use Jelix\Installer\WarmUp\FilePlace;
use Jelix\Installer\WarmUp\WarmUpLauncherInterface;

class ContainerWarmUp implements WarmUpLauncherInterface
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
        $builder = new ContainerBuilder();
        $builder->useAutowiring(true);
        $builder->useAttributes(true);
        $builder->enableCompilation($this->app->varLibPath.'di/cache');
        $builder->writeProxiesToFile(true, $this->app->varLibPath.'di/proxies');
        $builder->addDefinitions(__DIR__.'/php-di.php');
        foreach ($modulesList as $modulePath) {
            $path = $modulePath.DIRECTORY_SEPARATOR.'php-di.php';
            if (file_exists($path)) {
                $builder->addDefinitions($path);
            }
        }
        $path = $this->app->appPath.'app/system/php-di.php';
        if (file_exists($path)) {
            $builder->addDefinitions($path);
        }
        $builder->build();
    }

    public function doesItSupportFile(FilePlace $file): bool
    {
        return basename($file->filePath) == 'php-di.php';
    }

    public function launchOnFile(FilePlace $file): void
    {
        // we need to recompile all files
        $this->launch($this->app->getEnabledModulesPaths(), WarmUpLauncherInterface::STEP_POSTINSTALL);
    }
}
