<?php
/**
 * bareos-webui "Wizard" module:
 * graphical creation of backups (FileSet + Schedule + Job) and clients.
 */

namespace Wizard;

use Wizard\Model\WizardModel;

class Module
{
    public function getAutoloaderConfig()
    {
        return array(
            'Laminas\Loader\ClassMapAutoloader' => array(
                __DIR__ . '/autoload_classmap.php',
            ),
            'Laminas\Loader\StandardAutoloader' => array(
                'namespaces' => array(
                    __NAMESPACE__ => __DIR__ . '/src/' . __NAMESPACE__,
                ),
            ),
        );
    }

    public function getConfig()
    {
        return include __DIR__ . '/config/module.config.php';
    }

    public function getServiceConfig()
    {
        return array(
            'factories' => array(
                'Wizard\Model\WizardModel' => function () {
                    return new WizardModel();
                },
            ),
        );
    }
}
