<?php

/**
 * @author     Laurent Jouanneau
 * @copyright  2014-2026 Laurent Jouanneau
 *
 * @see       http://jelix.org
 *
 * @licence    http://www.gnu.org/licenses/lgpl.html GNU Lesser General Public Licence, see LICENCE file
 */

namespace Jelix\Core\Infos;

use Jelix\IniFile\IniModifier;

/**
 * Allow to read and modify framework.ini.php and localframework.ini.php files.
 *
 * See  ../Config/framework.ini.php to know the structure of the ini file.
 */
class FrameworkInfos
{
    /**
     * @var IniModifier
     */
    protected $iniFile;

    /**
     * @var IniModifier
     */
    protected $iniLocalFile;

    /**
     * @var EntryPoint[] keys are filename
     */
    protected $entrypoints = array();

    /**
     * @var EntryPoint[] keys are filename
     */
    protected $localEntrypoints = array();

    /**
     * @var string
     */
    protected $defaultEntryPoint = '';

    /**
     * @var ModuleStatusDeclaration[]
     */
    protected $modules = array();

    /**
     * @var ModuleStatusDeclaration[]
     */
    protected $localModules = array();

    /**
     * @var array list of modules having a specific path
     */
    protected $allDeclaredModulePaths = array();

    /**
     * @var null|bool indicate if all modules are enabled by default
     *                null=not set into the ini file
     */
    protected $enableAllModules;

    /**
     * @var null|bool indicate if all installers are disabled
     *                null=not set into the ini file
     */
    protected $disableInstallers;

    /**
     * @var array
     */
    protected $warmUpLauncherClasses = array();

    /**
     * @var array
     */
    protected $localWarmUpLauncherClasses = array();

    /**
     * FrameworkInfos constructor.
     *
     * @param string $frameworkFile      the path to the framework.ini.php file
     * @param string $localFrameworkFile the path to the localframework.ini.php file
     */
    public function __construct($frameworkFile, $localFrameworkFile = '')
    {
        $this->iniFile = new IniModifier($frameworkFile, ';<?php die(\'\');?>');
        $this->readIniFile($this->iniFile);

        if ($localFrameworkFile != '') {
            $this->iniLocalFile = new IniModifier($localFrameworkFile, ';<?php die(\'\');?>');
            $this->readIniFile($this->iniLocalFile, true);
        }

        if (!$this->defaultEntryPoint && count($this->entrypoints)) {
            $ep = $this->getEntryPointInfo('index');
            if (!$ep) {
                $epid = array_keys($this->entrypoints)[0];
                $ep = $this->getEntryPointInfo($epid);
            }
            $this->defaultEntryPoint = $ep->getId();
        }
    }

    protected function readIniFile(IniModifier $iniFile, $isLocal = false)
    {
        foreach ($iniFile->getSectionList() as $section) {

            if (preg_match('/^module\:(.*)$/', $section, $m)) {
                $name = $m[1];
                $values = $iniFile->getValues($section);
                if ($values) {
                    $module = new ModuleStatusDeclaration($name, $values, !$isLocal);
                    $this->addModule($module);
                }

                continue;
            }

            if ($section == 'installation') {
                $this->enableAllModules = $iniFile->getValue('enableAllModules', $section);
                $this->disableInstallers = $iniFile->getValue('disableInstallers', $section);

                continue;
            }

            if (preg_match('/^entrypoint\:(.*)$/', $section, $m)) {
                $name = $m[1];
                $configValue = $iniFile->getValue('config', $section);
                $typeValue = $iniFile->getValue('type', $section);
                if ($typeValue === null) {
                    $typeValue = '';
                }
                if ($configValue) {
                    if ($isLocal) {
                        $ep = $this->addLocalEntryPointInfo($name, $configValue, $typeValue);
                    } else {
                        $ep = $this->addEntryPointInfo($name, $configValue, $typeValue);
                    }
                    if ($iniFile->getValue('default', $section)) {
                        $this->defaultEntryPoint = $ep->getId();
                    }
                }
            } else if ($section == 'warmup') {
                $launchers = $iniFile->getValue('launchers', 'warmup');
                if (is_string($launchers) && $launchers != '') {
                    $launchers = [$launchers];
                }
                if (is_array($launchers)) {
                    if ($isLocal) {
                        $this->localWarmUpLauncherClasses = array_merge($this->localWarmUpLauncherClasses, $launchers);
                    } else {
                        $this->warmUpLauncherClasses = array_merge($this->warmUpLauncherClasses, $launchers);
                    }
                }
            }
        }
    }

    /**
     * @param mixed $id
     *
     * @return null|EntryPoint
     */
    public function getEntryPointInfo($id)
    {
        if (strpos($id, '.php') !== false) {
            $id = substr($id, 0, -4);
        }

        if (isset($this->localEntrypoints[$id])) {
            return $this->localEntrypoints[$id];
        }

        if (isset($this->entrypoints[$id])) {
            return $this->entrypoints[$id];
        }

        return null;
    }

    /**
     * @return null|EntryPoint
     */
    public function getDefaultEntryPointInfo()
    {
        if ($this->defaultEntryPoint) {
            return $this->getEntryPointInfo($this->defaultEntryPoint);
        }

        return null;
    }

    /**
     * @return EntryPoint[]
     */
    public function getEntryPoints()
    {
        return array_merge($this->entrypoints, $this->localEntrypoints);
    }

    public function addEntryPointInfo($fileName, $configFileName, $type = 'classic')
    {
        if (strpos($fileName, '.php') !== false) {
            $fileName = substr($fileName, 0, -4);
        }

        $this->entrypoints[$fileName] = new EntryPoint($fileName, $configFileName, $type);
        if (!$this->defaultEntryPoint) {
            $this->defaultEntryPoint = $fileName;
        }

        return $this->entrypoints[$fileName];
    }

    public function addLocalEntryPointInfo($fileName, $configFileName, $type = 'classic')
    {
        if (!$this->iniLocalFile) {
            throw new \UnexpectedValueException('no local framework ini file has been given to FrameworkInfos');
        }
        if (strpos($fileName, '.php') !== false) {
            $fileName = substr($fileName, 0, -4);
        }

        $this->localEntrypoints[$fileName] = new EntryPoint($fileName, $configFileName, $type);
        $this->localEntrypoints[$fileName]->setAsLocal();

        return $this->localEntrypoints[$fileName];
    }

    public function removeEntryPointInfo($fileName)
    {
        if (strpos($fileName, '.php') !== false) {
            $id = substr($fileName, 0, -4);
        } else {
            $id = $fileName;
            $fileName .= '.php';
        }
        unset($this->entrypoints[$id], $this->localEntrypoints[$id]);

        if ($this->defaultEntryPoint == $id) {
            if (count($this->entrypoints)) {
                if (isset($this->entrypoints['index'])) {
                    $this->defaultEntryPoint = 'index';
                } else {
                    $this->defaultEntryPoint = array_keys($this->entrypoints)[0];
                }
            } else {
                $this->defaultEntryPoint = '';
            }
        }
        $this->iniFile->removeSection('entrypoint:'.$fileName);
        if ($this->iniLocalFile) {
            $this->iniLocalFile->removeSection('entrypoint:'.$fileName);
        }
    }

    public function addModule(ModuleStatusDeclaration $module)
    {
        if ($module->isNative) {
            $this->modules[$module->name] = $module;
        } else {
            if (!$this->iniLocalFile) {
                throw new \UnexpectedValueException('no local framework ini file has been given to FrameworkInfos.Cannot declare modules installed locally.');
            }
            $this->localModules[$module->name] = $module;
        }
        $path = $module->path;
        if ($path != '') {
            $this->allDeclaredModulePaths[$module->name] = $path;
        }
    }

    public function updateModule(ModuleStatusDeclaration $module)
    {
        if ($module->isNative) {
            $this->modules[$module->name] = $module;
            unset($this->localModules[$module->name]);
        } else {
            if (!$this->iniLocalFile) {
                throw new \UnexpectedValueException('no local framework ini file has been given to FrameworkInfos.Cannot declare modules installed locally.');
            }
            $this->localModules[$module->name] = $module;
        }
        $path = $module->path;
        if ($path != '') {
            $this->allDeclaredModulePaths[$module->name] = $path;
        } else {
            unset($this->allDeclaredModulePaths[$module->name]);
        }
    }

    /**
     * @param string $name
     *
     * @return null|ModuleStatusDeclaration
     */
    public function getModule($name)
    {
        $nativeModule = null;
        if (isset($this->modules[$name])) {
            $nativeModule = $this->modules[$name];
        }

        if (isset($this->localModules[$name])) {
            $localModule = $this->localModules[$name];
            if (!$nativeModule) {
                return $localModule;
            }

            $combinedValues = array_merge(
                $nativeModule->getValuesForIni(),
                $localModule->getValuesForIni()
            );

            return new ModuleStatusDeclaration(
                $name,
                $combinedValues,
                // the module is considered as native if it is enabled
                // into the framework.ini.php.
                $nativeModule->isEnabled
            );
        }

        return $nativeModule;
    }

    public function removeModule($name)
    {
        unset($this->modules[$name], $this->localModules[$name]);
        $this->iniFile->removeSection('module:'.$name);
        if ($this->iniLocalFile) {
            $this->iniLocalFile->removeSection('module:'.$name);
        }
        unset($this->allDeclaredModulePaths[$name]);
    }

    /**
     * Give all modules declared into framework.ini.php and localframework.ini.php.
     *
     * @return ModuleStatusDeclaration[]
     */
    public function getModules()
    {
        $modules = $this->modules;

        foreach ($this->localModules as $name => $localModule) {
            if (isset($modules[$name])) {
                $combinedValues = array_merge(
                    $modules[$name]->getValuesForIni(),
                    $localModule->getValuesForIni()
                );
                $modules[$name] = new ModuleStatusDeclaration(
                    $name,
                    $combinedValues,
                    // the module is considered as native if it is enabled
                    // into the framework.ini.php.
                    $modules[$name]->isEnabled
                );
            } else {
                $modules[$name] = $localModule;
            }
        }

        return $modules;
    }

    public function getModulesPaths()
    {
        $modules = array_map(function (ModuleStatusDeclaration $mod) {
            return $mod->path;
        }, $this->modules);

        foreach ($this->localModules as $name => $localModule) {
            $modules[$name] = $localModule->path;
        }

        return $modules;
    }

    /**
     * list of module having a specific path declared into framework.ini.
     *
     * @return array . keys are module names, values are paths
     */
    public function getModulesDeclaredPaths()
    {
        return $this->allDeclaredModulePaths;
    }

    public function isAllModulesEnabled()
    {
        return (bool) $this->enableAllModules;
    }

    public function isInstallersDisabled()
    {
        return (bool) $this->disableInstallers;
    }



    public function addWarmUpLauncherClasses(array $classes)
    {
        foreach ($classes as $class) {
            if (!in_array($class, $this->warmUpLauncherClasses)) {
                $this->warmUpLauncherClasses[] = $class;
            }
        }
    }

    public function addLocalWarmUpLauncherClasses(array $classes)
    {
        if (!$this->iniLocalFile) {
            throw new \UnexpectedValueException('no local framework ini file has been given to FrameworkInfos');
        }
        foreach ($classes as $class) {
            if (!in_array($class, $this->localWarmUpLauncherClasses)) {
                $this->localWarmUpLauncherClasses[] = $class;
            }
        }
    }

    public function removeWarmUpLauncherClasses(array $classes)
    {
        foreach ($classes as $class) {
            if (($key = array_search($class, $this->warmUpLauncherClasses)) !== false) {
                unset($this->warmUpLauncherClasses[$key]);
            }
            if (($key = array_search($class, $this->localWarmUpLauncherClasses)) !== false) {
                unset($this->localWarmUpLauncherClasses[$key]);
            }
        }
    }

    public function getWarmUpLauncherClasses()
    {
        return array_merge($this->warmUpLauncherClasses, $this->localWarmUpLauncherClasses);
    }



    public function save()
    {
        $this->updateIni();
        $this->iniFile->save();
        if ($this->iniLocalFile && $this->iniLocalFile->isModified()) {
            $this->iniLocalFile->save();
        }
    }

    protected function updateIni()
    {
        foreach ($this->entrypoints as $item) {
            $this->updateEntrypointSection($this->iniFile, $item);
        }

        foreach ($this->modules as $module) {
            $this->updateModuleSection($this->iniFile, $module);
        }

        if ($this->enableAllModules !== null) {
            $this->iniFile->setValue('enableAllModules', $this->enableAllModules, 'installation');
        } else {
            $this->iniFile->removeValue('enableAllModules', 'installation');
        }

        if ($this->disableInstallers !== null) {
            $this->iniFile->setValue('disableInstallers', $this->disableInstallers, 'installation');
        } else {
            $this->iniFile->removeValue('disableInstallers', 'installation');
        }

        if ($this->warmUpLauncherClasses) {
            $this->iniFile->setValue('launchers', $this->warmUpLauncherClasses, 'warmup');
        }
        else {
            $this->iniFile->removeValue('launchers', 'warmup');
        }

        if ($this->iniLocalFile) {
            foreach ($this->localEntrypoints as $item) {
                $this->updateEntrypointSection($this->iniLocalFile, $item);
            }

            foreach ($this->localModules as $module) {
                $this->updateModuleSection($this->iniLocalFile, $module);
            }

            if ($this->localWarmUpLauncherClasses) {
                $this->iniLocalFile->setValue('launchers', $this->localWarmUpLauncherClasses, 'warmup');
            }
            else {
                $this->iniLocalFile->removeValue('launchers', 'warmup');
            }

        }

    }

    protected function updateEntrypointSection(IniModifier $ini, EntryPoint $ep)
    {
        $sectionName = 'entrypoint:'.$ep->getFile();
        $values = array(
            'config' => $ep->getConfigFile(),
            'type' => $ep->getType(),
        );
        $previous = $ini->getValues($sectionName);

        if ($ep->getId() == $this->defaultEntryPoint) {
            $values['default'] = true;
            $defaultChanged = !$previous || !isset($previous['default']) || !$previous['default'];
        } else {
            unset($values['default']);
            $defaultChanged = !$previous || (isset($previous['default']) && $previous['default']);
        }

        // if the section is already there, we should not do a setValues, else
        // the file will be marked as "modified" and will be rewritten.
        // we don't want that for framework.ini.php if we are in a local mode.
        if (!$previous
            || $defaultChanged
            || $values['config'] != $previous['config']
            || $values['type'] != $previous['type']) {
            $ini->setValues($values, $sectionName);
        }
    }

    protected function updateModuleSection(IniModifier $ini, ModuleStatusDeclaration $module)
    {
        $sectionName = 'module:'.$module->name;
        $values = $module->getValuesForIni();
        $previous = $ini->getValues($sectionName);

        // if the section is already there, we should not do a setValues, else
        // the file will be marked as "modified" and will be rewritten.
        // we don't want that for framework.ini.php if we are in a local mode.
        $newValues = $values;
        sort($newValues);
        sort($previous);
        if (!$previous
            || $newValues != $previous
        ) {
            $ini->setValues($values, $sectionName);
        }
    }

    /**
     * create a new FrameworkInfos object.
     *
     * @return FrameworkInfos
     */
    public static function load()
    {
        return new self(
            \jApp::appSystemPath('framework.ini.php'),
            \jApp::varConfigPath('localframework.ini.php')
        );
    }
}
