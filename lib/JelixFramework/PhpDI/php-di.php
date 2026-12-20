<?php

/**
 * @author      Laurent Jouanneau
 * @copyright   2026 Laurent Jouanneau
 *
 * @see      https://www.jelix.org
 *
 * @licence  http://www.gnu.org/licenses/lgpl.html GNU Lesser General Public Licence, see LICENCE file
 */
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

return array(

    EventDispatcherInterface::class => DI\factory(function (ContainerInterface $c) {
        return jApp::services()->eventDispatcher();
    }),
);
