<?php

/**
 * @author      Laurent Jouanneau
 * @copyright   2017-2026 Laurent Jouanneau
 *
 * @see         https://www.jelix.org
 *
 * @licence     GNU Lesser General Public Licence see LICENCE file or http://www.gnu.org/licenses/lgpl.html
 */

namespace Jelix\Installer;

use Jelix\Core\Config\AppConfig;
use Jelix\Core\Config\FrameworkConfigCompiler;
use Jelix\Core\Config\FrameworkConfigForInstaller;
use Jelix\Core\Infos\FrameworkInfos;
use Jelix\FileUtilities\Directory;
use Jelix\IniFile\IniModifier;
use Jelix\IniFile\IniModifierArray;
use Jelix\IniFile\IniModifierInterface;
use Jelix\IniFile\IniModifierReadOnly;
use Jelix\IniFile\IniReader;
use Jelix\IniFile\IniReaderInterface;
use Jelix\Routing\UrlMapping\XmlMapModifier;
use Jelix\Routing\UrlMapping\XmlRedefinedMapModifier;

/**
 * @since 1.7.0
 */
class GlobalSetup
{
    /**
     * the ini file: jelix/core/defaultconfig.ini.php.
     *
     * @var IniReader
     */
    protected $defaultConfigIni;

    /**
     * the mainconfig.ini.php of the application.
     *
     * @var IniModifier
     */
    protected $mainConfigIni;

    /**
     * the localconfig.ini.php of the application.
     *
     * @var IniModifier
     */
    protected $localConfigIni;

    /**
     * the liveconfig.ini.php of the application.
     *
     * @var IniModifier
     */
    protected $liveConfigIni;

    /**
     * @var XmlMapModifier
     */
    protected $urlMapModifier;

    /**
     * @var XmlRedefinedMapModifier
     */
    protected $urlLocalMapModifier;

    /**
     * @var IniModifier it represents the profiles.ini.php file.
     */
    protected $profilesIni;

    /**
     * @var IniModifier it represents the installer.ini.php file.
     */
    protected $installerIni;

    /**
     * it represents the install/uninstall/uninstaller.ini.php file.
     *
     * This file contain informations about modules that are disabled by the developer,
     * and for which there are no more sources, only an uninstaller script.
     *
     * @var IniModifier
     */
    protected $mainUninstallerIni;

    /**
     * it represents the var/config/uninstall/uninstaller.ini.php file.
     *
     * This file contain informations about modules that are disabled by the user, and for which
     * there are no more sources, only an uninstaller script.
     *
     * @var IniModifier
     */
    protected $localUninstallerIni;

    /**
     * list of entry point and their properties.
     *
     * @var EntryPoint[] keys are entry point id
     */
    protected $entryPoints = array();

    /**
     * @var EntryPoint
     */
    protected $mainEntryPoint;

    /**
     * list of modules.
     *
     * @var ModuleInstallerLauncher[] key: module name
     */
    protected $modules = array();

    /**
     * list of ghost modules.
     *
     * ghost module is a module for which we have only its uninstaller
     *
     * @var ModuleInstallerLauncher[] key: module name
     */
    protected $ghostModules = array();

    /**
     * @var FrameworkInfos
     */
    protected $frameworkInfos;

    /**
     * @var bool true if the configuration can be modified
     */
    protected $readWriteConfigMode = true;

    /**
     * GlobalSetup constructor.
     *
     * @param null|FrameworkInfos|string $frameworkFileName
     * @param null|string                $mainConfigFileName
     * @param null|string                $localConfigFileName
     * @param null|string                $urlXmlFileName
     * @param null|string                $urlLocalXmlFileName
     * @param null|mixed                 $localFrameworkFileName
     */
    public function __construct(
        $frameworkFileName = null,
        $localFrameworkFileName = null,
        $mainConfigFileName = null,
        $localConfigFileName = null,
        $urlXmlFileName = null,
        $urlLocalXmlFileName = null
    ) {
        if ($frameworkFileName instanceof FrameworkInfos) {
            $this->frameworkInfos = $frameworkFileName;
        } else {
            if (!$frameworkFileName) {
                $frameworkFileName = \jApp::appSystemPath('framework.ini.php');
            }
            if (!$localFrameworkFileName) {
                $localFrameworkFileName = \jApp::varConfigPath('localframework.ini.php');
            }
            $this->frameworkInfos = new FrameworkInfos($frameworkFileName, $localFrameworkFileName);
        }

        $profileIniFileName = \jApp::varConfigPath('profiles.ini.php');
        if (!file_exists($profileIniFileName)) {
            $profileIniDist = \jApp::varConfigPath('profiles.ini.php.dist');
            if (file_exists($profileIniDist)) {
                copy($profileIniDist, $profileIniFileName);
            } else {
                file_put_contents($profileIniFileName, ';<?php die(\'\');?> ');
            }
        }

        $this->profilesIni = new IniModifier($profileIniFileName);

        if (!$mainConfigFileName) {
            $mainConfigFileName = \jApp::mainConfigFile();
        }

        if (!$localConfigFileName) {
            $localConfigFileName = \jApp::varConfigPath('localconfig.ini.php');
            if (!file_exists($localConfigFileName)) {
                $localConfigDist = \jApp::varConfigPath('localconfig.ini.php.dist');
                if (file_exists($localConfigDist)) {
                    copy($localConfigDist, $localConfigFileName);
                } else {
                    file_put_contents($localConfigFileName, ';<?php die(\'\');?> static local configuration');
                }
            }
        }

        $liveConfigFileName = \jApp::varConfigPath('liveconfig.ini.php');
        if (!file_exists($liveConfigFileName)) {
            file_put_contents($liveConfigFileName, ';<?php die(\'\');?> live local configuration');
        }

        $this->defaultConfigIni = new IniReader(AppConfig::getDefaultConfigFile());

        $this->mainConfigIni = new IniModifier($mainConfigFileName);

        $this->localConfigIni = new IniModifier($localConfigFileName);

        $this->liveConfigIni = new IniModifier($liveConfigFileName);

        $this->installerIni = $this->loadInstallerIni();

        \jFile::createDir(\jApp::appPath('install/uninstall'));
        $this->mainUninstallerIni = new IniModifier(
            \jApp::appPath('install/uninstall/uninstaller.ini.php'),
            ";<?php die(''); ?>
; for security reasons , don't remove or modify the first line
; don't modify this file if you don't know what you do. it is generated automatically by jInstaller

"
        );

        \jFile::createDir(\jApp::varConfigPath('uninstall'));
        $this->localUninstallerIni = new IniModifier(
            \jApp::varConfigPath('uninstall/uninstaller.ini.php'),
            ";<?php die(''); ?>
; for security reasons , don't remove or modify the first line
; don't modify this file if you don't know what you do. it is generated automatically by jInstaller

"
        );

        if (!$urlXmlFileName) {
            $ini = $this->getSystemConfigIni();
            $ini['local'] = $this->localConfigIni;
            $urlXmlFileName = \jApp::appSystemPath($ini->getValue('significantFile', 'urlengine'));
            $urlLocalXmlFileName = \jApp::varConfigPath($ini->getValue('localSignificantFile', 'urlengine'));
        }
        $this->urlMapModifier = new XmlMapModifier($urlXmlFileName, true);
        $this->urlLocalMapModifier = new XmlRedefinedMapModifier(
            $this->urlMapModifier,
            $urlLocalXmlFileName
        );

        $this->readEntryPointData();
        $this->readModuleInfos();

        // be sure temp path is ready
        $chmod = $this->getSystemConfigIni()->getValue('chmodDir');
        \jFile::createDir(\jApp::tempPath(), intval($chmod, 8));
    }

    /**
     * @param bool $rwMode indicate if the configuration can be modified or not
     */
    public function setReadWriteConfigMode($rwMode)
    {
        $this->readWriteConfigMode = $rwMode;
    }

    /**
     * @return bool true if the configuration can be modified
     */
    public function isReadWriteConfigMode()
    {
        return $this->readWriteConfigMode;
    }

    /**
     * read the list of entrypoint from the project.xml file
     * and read all modules data used by each entry point.
     *
     * @throws \Exception
     */
    protected function readEntryPointData()
    {
        $configFileList = array();
        $entryPoints = $this->frameworkInfos->getEntryPoints();
        if (!count($entryPoints)) {
            throw new \Exception('No entrypoint declaration into framework.ini.php');
        }

        $defaultEntryPoint = $this->frameworkInfos->getDefaultEntryPointInfo();

        // read all entry points data
        foreach ($entryPoints as $entrypoint) {

            // ignore entry point which have the same config file of an other one
            if (isset($configFileList[$entrypoint->getConfigFile()])) {
                continue;
            }

            $configFileList[$entrypoint->getConfigFile()] = true;

            // we create an object corresponding to the entry point
            $ep = $this->createEntryPointObject(
                $entrypoint->getConfigFile(),
                $entrypoint->getFile(),
                $entrypoint->getType(),
                $entrypoint->isLocal()
            );
            $epId = $ep->getEpId();

            if ($defaultEntryPoint->getId() == $entrypoint->getId()) {
                $this->mainEntryPoint = $ep;
            }

            $this->entryPoints[$epId] = $ep;
        }
    }

    /**
     * @internal for tests
     *
     * @param mixed $configFile
     * @param mixed $file
     * @param mixed $type
     * @param mixed $isLocalEp
     */
    protected function createEntryPointObject($configFile, $file, $type, $isLocalEp)
    {
        return new EntryPoint($this, $configFile, $file, $type, $isLocalEp);
    }

    protected function readModuleInfos()
    {
        // now let's read all module properties
        $modulesList = $this->getFrameworkConfig()->getAllModulesPathsList();

        foreach ($modulesList as $name => $path) {
            $compModule = $this->createComponentModule($name, $path);
            $this->addModuleComponent($compModule);
        }

        // load ghost modules we have to uninstall
        $uninstallersDir = \jApp::varConfigPath('uninstall');
        if (file_exists($uninstallersDir)) {
            $this->readUninstallerFile($uninstallersDir, $this->localUninstallerIni);
        }

        $uninstallersDir = \jApp::appPath('install/uninstall');
        if (file_exists($uninstallersDir)) {
            $this->readUninstallerFile($uninstallersDir, $this->mainUninstallerIni);
        }

        // remove information about modules that don't exist anymore
        $modules = $this->installerIni->getValues('modules');
        foreach ($modules as $key => $value) {
            $l = explode('.', $key);
            if (count($l) <= 1) {
                continue;
            }
            if (!isset($modulesList[$l[0]]) && !isset($this->ghostModules[$l[0]])) {
                $this->installerIni->removeValue($key, 'modules');
            }
        }
    }

    /**
     * @param string      $uninstallersDir
     * @param IniModifier $uninstallerIni
     *
     * @throws Exception
     */
    protected function readUninstallerFile($uninstallersDir, $uninstallerIni)
    {
        $dir = new \DirectoryIterator($uninstallersDir);
        $modulesInfos = $uninstallerIni->getValues('modules');

        foreach ($dir as $dirContent) {
            if ($dirContent->isDot() || !$dirContent->isDir()) {
                continue;
            }

            $moduleName = $dirContent->getFilename();
            $modulePath = $dirContent->getPathname().'/';
            $isInstalled = $this->installerIni->getValue($moduleName.'.installed', 'modules');
            if (isset($this->modules[$moduleName])) {
                // sources are still there. If the module is disabled and installed, let's consider it
                // as a ghost module, so its uninstaller will be called.
                if ($isInstalled && !$this->modules[$moduleName]->isEnabled()) {
                    // sources are still there, let's use the uninstall script of the module instead of
                    // the uninstall script of the uninstall directory. It may have changed, or disappeared.
                    $modulePath = $this->modules[$moduleName]->getPath();
                } else {
                    continue;
                }
            } elseif (!$isInstalled
                || !isset($modulesInfos[$moduleName.'.enabled'])
            ) {
                // sources are gone, and the module is uninstalled or there are no information about the module
                // into uninstaller.ini, we should ignore it
                continue;
            }

            $moduleParameters = array(
                'enabled' => false,
                'installed' => 1,
                'version' => (string) $this->installerIni->getValue($moduleName.'.version', 'modules'),
            );
            if (isset($modulesInfos[$moduleName.'.dbprofile'])) {
                $moduleParameters['dbprofile'] = $modulesInfos[$moduleName.'.dbprofile'];
            }

            if (isset($modulesInfos[$moduleName.'.installparam'])) {
                $moduleParameters['installparam'] = $modulesInfos[$moduleName.'.installparam'];
            }

            if (isset($modulesInfos[$moduleName.'.skipinstaller'])) {
                $moduleParameters['skipinstaller'] = $modulesInfos[$moduleName.'.skipinstaller'];
            }

            $moduleStatus = new ModuleStatus(
                $moduleName,
                $modulePath,
                $moduleParameters,
                true
            );

            $this->ghostModules[$moduleName] = new ModuleInstallerLauncher($moduleStatus, $this);
            $this->ghostModules[$moduleName]->init();
        }
    }

    public function addModuleComponent(ModuleInstallerLauncher $compModule)
    {
        $name = $compModule->getName();
        $this->modules[$name] = $compModule;
        $compModule->init();
        $this->installerIni->setValue($name.'.installed', $compModule->isInstalled(), 'modules');
        $this->installerIni->setValue($name.'.version', $compModule->getInstalledVersion(), 'modules');
    }

    /**
     * @internal for tests
     *
     * @param mixed $name
     * @param mixed $path
     *
     * @return ModuleInstallerLauncher
     */
    protected function createComponentModule($name, $path)
    {
        $fmkConfig = $this->getFrameworkConfig();
        $moduleStatus = $fmkConfig->getModuleStatus($name);

        $moduleDecl = $this->frameworkInfos->getModule($name);
        if (!$moduleDecl) {
            // module not installed yet
            $scope = $this->forLocalConfiguration ? ModuleStatus::CONFIG_SCOPE_LOCAL : ModuleStatus::CONFIG_SCOPE_APP;
        } else {
            $scope = $moduleDecl->isNative ? ModuleStatus::CONFIG_SCOPE_APP : ModuleStatus::CONFIG_SCOPE_LOCAL;
        }
        $moduleStatus->configurationScope = $scope;

        return new ModuleInstallerLauncher($moduleStatus, $this);
    }

    /**
     * @param string $name
     *
     * @return null|ModuleInstallerLauncher
     */
    public function getModuleComponent($name)
    {
        if (isset($this->modules[$name])) {
            return $this->modules[$name];
        }

        if (isset($this->ghostModules[$name])) {
            return $this->ghostModules[$name];
        }

        return null;
    }

    /**
     * @return ModuleInstallerLauncher[]
     */
    public function getModuleComponentsList()
    {
        return $this->modules;
    }

    /**
     * @return ModuleInstallerLauncher[]
     */
    public function getEnabledModuleComponentsList()
    {
        return array_filter($this->modules, function ($module) {
            return $module->isEnabled();
        });
    }

    /**
     * @return \Generator
     */
    public function getModuleInfosAndStatuses()
    {
        foreach ($this->modules as $name => $component) {
            yield array(
                $component->getModuleInfos(),
                $component->getModuleStatus(),
            );
        }
    }

    /**
     * List of modules that should be uninstall and we
     * have only their uninstaller into install/uninstall/ or var/config/uninstall.
     *
     * @return ModuleInstallerLauncher[]
     */
    public function getGhostModuleComponents()
    {
        return $this->ghostModules;
    }

    /**
     * @return \Generator
     */
    public function getGhostModuleInfosAndStatuses()
    {
        foreach ($this->ghostModules as $name => $component) {
            yield array(
                $component->getModuleInfos(),
                $component->getModuleStatus(),
            );
        }
    }

    /**
     * @return FrameworkInfos
     */
    public function getFrameworkInfos()
    {
        return $this->frameworkInfos;
    }

    protected $frameworkConfig;

    public function getFrameworkConfig($newInstance = false): FrameworkConfigForInstaller
    {
        if ($this->frameworkConfig === null || $newInstance || $this->installerIni->isModified()) {
            $this->installerIni->save();
            $compiler = new FrameworkConfigCompiler(
                \jApp::app(),
                $this->frameworkInfos,
                $this->installerIni->getFileName(),
            );

            $this->frameworkConfig = $compiler->compileForInstaller();
        }

        return $this->frameworkConfig;
    }

    /**
     * @return EntryPoint
     */
    public function getMainEntryPoint()
    {
        return $this->mainEntryPoint;
    }

    /**
     * @return EntryPoint[]
     */
    public function getEntryPointsList()
    {
        return $this->entryPoints;
    }

    /**
     * @param mixed $epId
     *
     * @return EntryPoint
     */
    public function getEntryPointById($epId)
    {
        if (isset($this->entryPoints[$epId])) {
            return $this->entryPoints[$epId];
        }

        return null;
    }

    /**
     * @param mixed $type
     *
     * @return EntryPoint[]
     */
    public function getEntryPointsByType($type = 'classic')
    {
        $list = array();
        foreach ($this->entryPoints as $id => $ep) {
            if ($ep->getType() == $type) {
                $list[$id] = $ep;
            }
        }

        return $list;
    }

    /**
     * the combined global config files, defaultconfig.ini.php and mainconfig.ini.php.
     *
     * @param mixed $forceReadOnly
     *
     * @return IniModifierArray
     */
    public function getSystemConfigIni($forceReadOnly = false)
    {
        return new IniModifierArray(array(
            'default' => $this->defaultConfigIni,
            'main' => $this->getMainConfigIni($forceReadOnly),
        ));
    }

    /**
     * All combined config files :  defaultconfig.ini.php, mainconfig.ini.php
     * localconfig.ini.php and liveconfig.ini.php.
     *
     * @param bool $forceReadOnly
     *
     * @return IniModifierArray
     */
    public function getFullConfigIni($forceReadOnly = false)
    {
        $ini = $this->getSystemConfigIni($forceReadOnly);
        $ini['local'] = $this->getLocalConfigIni($forceReadOnly);
        $ini['live'] = $this->getLiveConfigIni($forceReadOnly);

        return $ini;
    }

    /**
     * the defaultconfig.ini.php file.
     *
     * @return IniReader
     */
    public function getDefaultConfigIni()
    {
        return $this->defaultConfigIni;
    }

    /**
     * the mainconfig.ini.php file.
     *
     * @param mixed $forceReadOnly
     *
     * @return IniModifierInterface|IniReaderInterface
     */
    public function getMainConfigIni($forceReadOnly = false)
    {
        if ($forceReadOnly || !$this->readWriteConfigMode) {
            return new IniModifierReadOnly($this->mainConfigIni);
        }

        return $this->mainConfigIni;
    }

    /**
     * the localconfig.ini.php file.
     *
     * @param mixed $forceReadOnly
     *
     * @return IniModifierInterface|IniReaderInterface
     */
    public function getLocalConfigIni($forceReadOnly = false)
    {
        if ($forceReadOnly || !$this->readWriteConfigMode) {
            return new IniModifierReadOnly($this->localConfigIni);
        }

        return $this->localConfigIni;
    }

    /**
     * the liveconfig.ini.php file.
     *
     * @param mixed $forceReadOnly
     *
     * @return IniModifierInterface|IniReaderInterface
     */
    public function getLiveConfigIni($forceReadOnly = false)
    {
        if ($forceReadOnly || !$this->readWriteConfigMode) {
            return new IniModifierReadOnly($this->liveConfigIni);
        }

        return $this->liveConfigIni;
    }

    /**
     * the profiles.ini.php file.
     *
     * @param mixed $forceReadOnly
     *
     * @return IniModifierInterface|IniReaderInterface
     */
    public function getProfilesIni($forceReadOnly = false)
    {
        if ($forceReadOnly || !$this->readWriteConfigMode) {
            return new IniModifierReadOnly($this->profilesIni);
        }

        return $this->profilesIni;
    }

    /**
     * the installer.ini.php.
     *
     * @return IniModifier
     */
    public function getInstallerIni()
    {
        return $this->installerIni;
    }

    /**
     * Backup the uninstall.php outside the module.
     *
     * It allows to run the uninstall.php script of the module, even if the
     * module does not exist anymore. This could be the case when the module is
     * bundled into a composer package, and we removed the composer package from
     * composer.json before deploying the application.
     * The script is copied into the install/uninstall or var/config/uninstall/ directory.
     *
     * For some components that don't have an uninstaller script, we should
     * reference them into uninstaller.ini.php anyway, because we need their
     * information because they are reverse dependencies of another module
     * we should uninstall.
     *
     * @param ModuleStatus $moduleStatus
     *
     * @return bool true if there is an uninstall.php script
     */
    public function saveUninstallerData($moduleStatus)
    {
        if ($this->forLocalConfiguration) {
            $uninstallerIni = $this->localUninstallerIni;
            $targetPath = \jApp::varConfigPath('uninstall/');
        } else {
            $uninstallerIni = $this->mainUninstallerIni;
            $targetPath = \jApp::appPath('install/uninstall/');
        }

        $targetPath .= $moduleStatus->getName();
        \jFile::createDir($targetPath);
        copy($moduleStatus->getPath().'module.xml', $targetPath.'/module.xml');
        $moduleStatus->registerToUninstall($uninstallerIni);

        if (file_exists($moduleStatus->getPath().'install/uninstall.php')) {
            \jFile::createDir($targetPath.'/install');
            copy(
                $moduleStatus->getPath().'install/uninstall.php',
                $targetPath.'/install/uninstall.php'
            );

            return true;
        }

        return false;
    }

    /**
     * @param ModuleStatus $moduleStatus
     */
    public function clearUninstallerData($moduleStatus)
    {
        if ($this->forLocalConfiguration) {
            $ini = $this->localUninstallerIni;
            $path = \jApp::varConfigPath('uninstall/');
        } else {
            $ini = $this->mainUninstallerIni;
            $path = \jApp::appPath('install/uninstall/');
        }
        $moduleStatus->clearInfos($ini);
        Directory::remove($path.$moduleStatus->getName(), true);
    }

    public function saveUninstallerIni()
    {
        $this->localUninstallerIni->save();
        $this->mainUninstallerIni->save();
    }

    /**
     * @return IniModifier the modifier for the installer.ini.php file
     *
     * @throws \Exception
     */
    protected function loadInstallerIni()
    {
        if (!file_exists(\jApp::varConfigPath('installer.ini.php'))) {
            if (@file_put_contents(\jApp::varConfigPath('installer.ini.php'), ";<?php die(''); ?>
; for security reasons , don't remove or modify the first line
; don't modify this file if you don't know what you do. it is generated automatically by jInstaller

") === false) {
                throw new \Exception('impossible to create var/config/installer.ini.php');
            }
        } else {
            copy(\jApp::varConfigPath('installer.ini.php'), \jApp::varConfigPath('installer.bak.ini.php'));
        }

        return new IniModifier(\jApp::varConfigPath('installer.ini.php'));
    }

    /**
     * @return XmlMapModifier
     */
    public function getUrlModifier()
    {
        return $this->urlMapModifier;
    }

    /**
     * @return XmlMapModifier
     */
    public function getLocalUrlModifier()
    {
        return $this->urlLocalMapModifier;
    }

    /**
     * Declare a new entry point.
     *
     * @param string $epId
     * @param string $epType
     * @param string $configFileName
     *
     * @throws \Exception
     */
    public function declareNewEntryPoint($epId, $epType, $configFileName)
    {
        if (strpos($epId, '.php') !== false) {
            $epId = substr($epId, 0, -4);
        }

        // if ($this->frameworkInfos->getEntryPointInfo($epId)) {
        //    throw new \Exception("There is already an entrypoint with the same name ({$epId}, {$epType})");
        // }

        if ($this->forLocalConfiguration()) {
            $this->frameworkInfos->addLocalEntryPointInfo($epId, $configFileName, $epType);
        } else {
            $this->frameworkInfos->addEntryPointInfo($epId, $configFileName, $epType);
        }
        $this->frameworkInfos->save();

        $ep = $this->createEntryPointObject($configFileName, $epId.'.php', $epType, $this->forLocalConfiguration());
        $this->entryPoints[$epId] = $ep;

        if ($this->forLocalConfiguration()) {
            $this->urlLocalMapModifier->addEntryPoint($epId, $epType);
        } else {
            $this->urlMapModifier->addEntryPoint($epId, $epType);
        }
    }

    /**
     * Undeclare an entry point.
     *
     * @param string $epId
     *
     * @throws \Exception
     */
    public function undeclareEntryPoint($epId)
    {
        if (strpos($epId, '.php') !== false) {
            $epId = substr($epId, 0, -4);
        }

        $ep = $this->frameworkInfos->getEntryPointInfo($epId);
        if (!$ep) {
            return;
        }

        $this->frameworkInfos->removeEntryPointInfo($epId);
        $this->frameworkInfos->save();

        unset($this->entryPoints[$epId]);

        $this->urlLocalMapModifier->removeEntryPoint($epId);
        $this->urlMapModifier->removeEntryPoint($epId);
    }

    protected $installerContexts = array();

    public function getInstallerContexts($moduleName)
    {
        $contexts = $this->installerIni->getValue($moduleName.'.contexts', '__modules_data');
        if ($contexts !== null && $contexts !== '') {
            $contexts = explode(',', $contexts);
        } else {
            $contexts = array();
        }

        return $contexts;
    }

    public function updateInstallerContexts($moduleName, $contexts)
    {
        $this->installerIni->setValue($moduleName.'.contexts', implode(',', $contexts), '__modules_data');
    }

    public function removeInstallerContexts($moduleName)
    {
        $this->installerIni->removeValue($moduleName.'.contexts', '__modules_data');
    }

    public function registerWarmupLauncherClasses($classes)
    {
        if ($this->forLocalConfiguration()) {
            $this->frameworkInfos->addLocalWarmUpLauncherClasses($classes);
        }
        else {
            $this->frameworkInfos->addWarmUpLauncherClasses($classes);
        }
        $this->frameworkInfos->save();
    }

    public function unregisterWarmupLauncherClasses($classes)
    {
        $this->frameworkInfos->removeWarmUpLauncherClasses($classes);
        $this->frameworkInfos->save();
    }

    /**
     * @param IniModifier $config
     * @param string      $name       the name of webassets
     * @param string      $collection the name of the webassets collection
     * @param bool        $force
     */
    public function declareWebAssetsInConfig(
        IniModifierInterface $config,
        $name,
        array $values,
        $collection,
        $force
    ) {
        $section = 'webassets_'.$collection;
        if (!$force && (
            $config->getValue($name.'.css', $section)
                || $config->getValue($name.'.js', $section)
                || $config->getValue($name.'.require', $section)
        )) {
            return;
        }

        if (isset($values['css'])) {
            $config->setValue($name.'.css', $values['css'], $section);
        } else {
            $config->removeValue($name.'.css', $section);
        }
        if (isset($values['js'])) {
            $config->setValue($name.'.js', $values['js'], $section);
        } else {
            $config->removeValue($name.'.js', $section);
        }
        if (isset($values['require'])) {
            $config->setValue($name.'.require', $values['require'], $section);
        } else {
            $config->removeValue($name.'.require', $section);
        }
    }

    /**
     * @param IniModifier $config
     * @param string      $name       the name of webassets
     * @param string      $collection the name of the webassets collection
     */
    public function removeWebAssetsFromConfig(
        IniModifierInterface $config,
        $name,
        $collection
    ) {
        $section = 'webassets_'.$collection;
        $config->removeValue($name.'.css', $section);
        $config->removeValue($name.'.js', $section);
        $config->removeValue($name.'.require', $section);
    }

    /**
     * return the section name of configuration of a plugin for the coordinator
     * or the IniModifier for the configuration file of the plugin if it exists.
     *
     * @param IniModifierInterface $config     the global configuration content
     * @param string               $pluginName
     *
     * @return null|array null if plugin is unknown, else array($iniModifier, $section)
     *
     * @throws Exception when the configuration filename is not found
     */
    public function getCoordPluginConf(
        IniModifierInterface $config,
        $pluginName
    ) {
        $conf = $config->getValue($pluginName, 'coordplugins');
        if (!$conf) {
            return null;
        }
        if ($conf === 1 || $conf === true) {
            $pluginConf = $config->getValues($pluginName);
            if ($pluginConf) {
                return array($config, $pluginName);
            }

            // old section naming. deprecated
            $pluginConf = $config->getValues('coordplugin_'.$pluginName);
            if ($pluginConf) {
                return array($config, 'coordplugin_'.$pluginName);
            }

            return null;
        }
        // the configuration value is a filename
        $confpath = \jApp::varConfigPath($conf);
        if (!file_exists($confpath)) {
            $confpath = \jApp::appSystemPath($conf);
            if (!file_exists($confpath)) {
                return null;
            }
        }

        if ($this->readWriteConfigMode) {
            $ini = new IniModifier($confpath);
        } else {
            $ini = new IniReader($confpath);
        }

        return array($ini, 0);
    }

    /**
     * @var ModuleInstallerLauncher
     */
    protected $currentProcessedModule;

    public function setCurrentProcessedModule($name)
    {
        if (isset($this->modules[$name])) {
            $this->currentProcessedModule = $this->modules[$name];
        } else {
            $this->currentProcessedModule = $this->ghostModules[$name];
        }
    }

    public function getCurrentModulePath()
    {
        return $this->currentProcessedModule->getPath();
    }

    /**
     * @var bool indicates if we should work on the local configuration or
     *           into the application configuration (dev mode)
     */
    private $forLocalConfiguration = false;

    /**
     * @param bool $forLocalConfiguration
     */
    public function setCurrentConfiguratorStatus($forLocalConfiguration)
    {
        $this->forLocalConfiguration = $forLocalConfiguration;
    }

    /**
     * @return bool indicates if we should work on the local configuration or
     *              into the application configuration
     */
    public function forLocalConfiguration()
    {
        return $this->forLocalConfiguration;
    }
}
