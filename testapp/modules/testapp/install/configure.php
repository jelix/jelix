<?php
/**
 * @package     testapp
 * @subpackage  testapp module
 * @author      Laurent Jouanneau
 * @contributor
 * @copyright   2026 Laurent Jouanneau
 * @link        http://www.jelix.org
 * @licence     GNU Lesser General Public Licence see LICENCE file or http://www.gnu.org/licenses/lgpl.html
 */
use Jelix\Routing\UrlMapping\EntryPointUrlModifier;
use Jelix\Routing\UrlMapping\MapEntry\ActionUrl;
use Jelix\Routing\UrlMapping\MapEntry\ModuleUrl;

class testappModuleConfigurator extends \Jelix\Installer\Module\Configurator
{

    public function declareUrls(EntryPointUrlModifier $registerOnEntryPoint)
    {
        $registerOnEntryPoint->havingName(
            'index',
            array(
                new ActionUrl('main:index', '/'),
                new ModuleUrl(),
            )
        );
    }

    public function getWarmupLauncherClasses()
    {
        return array('\Testapp\Tests\WarmupForHello');
    }

    function configure(\Jelix\Installer\Module\API\ConfigurationHelpers $helpers)
    {
    }
}