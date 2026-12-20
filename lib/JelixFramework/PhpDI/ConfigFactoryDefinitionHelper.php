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

use DI\Definition\Helper\FactoryDefinitionHelper;
use jApp as App;
use Psr\Container\ContainerInterface;

class ConfigFactoryDefinitionHelper extends FactoryDefinitionHelper
{
    /**
     * @param bool $decorate Is the factory decorating a previous definition?
     */
    public function __construct(string $configSelector, bool $decorate = false)
    {
        $parts = explode('.', $configSelector, 2);
        $sectionOrParameter = $parts[0];
        $parameterName = $parts[1] ?? null;

        $factory = function (ContainerInterface $c) use ($sectionOrParameter, $parameterName) {
            $value = App::config()->{$sectionOrParameter};
            if ($parameterName) {
                return $value[$parameterName];
            }

            return $value;
        };
        parent::__construct($factory, $decorate);
    }
}
