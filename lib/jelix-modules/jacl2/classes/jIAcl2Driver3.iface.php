<?php
/**
 * @package     jelix
 * @subpackage  jacl2
 *
 * @author      Laurent Jouanneau
 * @copyright   2026 Laurent Jouanneau
 *
 * @see        https://jelix.org
 * @licence     http://www.gnu.org/licenses/lgpl.html GNU Lesser General Public Licence, see LICENCE file
 *
 * @since 1.8.33
 */

/**
 * interface for jAcl2 drivers.
 *
 * @package jelix
 * @subpackage jacl2
 *
 * @since 1.8.33
 */
interface jIAcl2Driver3 extends jIAcl2Driver2
{
    /**
     *
     */
    public function clearSession();
}
