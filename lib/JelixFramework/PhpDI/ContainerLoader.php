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

/**
 * Load the container at runtime.
 */
class ContainerLoader
{
    public static function load(AppInstance $app)
    {
        $builder = new ContainerBuilder();
        if ($app->config->compilation['force']) {
            $builder->useAutowiring(true);
            $builder->useAttributes(true);
            $definitions = array(__DIR__.'/php-di.php');
            foreach ($app->getEnabledModulesPaths() as $modulePath) {
                $path = $modulePath.DIRECTORY_SEPARATOR.'php-di.php';
                if (file_exists($path)) {
                    $definitions[] = $path;
                }
            }
            $path = $app->appPath.'app/system/php-di.php';
            if (file_exists($path)) {
                $definitions[] = $path;
            }
            $builder->addDefinitions($definitions);
        } else {
            $builder->enableCompilation($app->varLibPath.'di/cache');
            $builder->writeProxiesToFile(true, $app->varLibPath.'di/proxies');
        }

        return $builder->build();
    }
}
