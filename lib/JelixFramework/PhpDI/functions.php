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

if (!function_exists('Jelix\PhpDI\config')) {
    /**
     * Helper for defining a container entry that is mapped to a jApp config parameter.
     *
     * @param string $configSelector the config parameter name `myparam` or the section
     *                               and the config parameter separated by a dot `mysection.myparam`
     */
    function config(string $configSelector): ConfigFactoryDefinitionHelper
    {
        return new ConfigFactoryDefinitionHelper($configSelector);
    }
}
