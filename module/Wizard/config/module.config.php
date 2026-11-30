<?php

return array(
    'controllers' => array(
        'invokables' => array(
            'Wizard\Controller\Wizard' => 'Wizard\Controller\WizardController',
        ),
    ),
    'controller_plugins' => array(
        'invokables' => array(
            'SessionTimeoutPlugin' => 'Application\Controller\Plugin\SessionTimeoutPlugin',
        ),
    ),
    'router' => array(
        'routes' => array(
            'wizard' => array(
                'type' => 'segment',
                'options' => array(
                    'route' => '/wizard[/][:action]',
                    'constraints' => array(
                        'action' => '[a-zA-Z][a-zA-Z0-9_-]*',
                    ),
                    'defaults' => array(
                        'controller' => 'Wizard\Controller\Wizard',
                        'action' => 'index',
                    ),
                ),
            ),
        ),
    ),
    // English is the source language. Translations live in ../language/<locale>.mo
    // (compiled from <locale>.po with msgfmt), the same gettext format the webui uses,
    // in their own text domain 'wizard', so they never override webui strings.
    // The locale is the one chosen at login.
    'translator' => array(
        'translation_file_patterns' => array(
            array(
                'type' => 'gettext',
                'base_dir' => __DIR__ . '/../language',
                'pattern' => '%s.mo',
                'text_domain' => 'wizard',
            ),
        ),
    ),
    'view_manager' => array(
        'template_path_stack' => array(
            'wizard' => __DIR__ . '/../view',
        ),
    ),
    // Adds the "Wizard" entry to the webui top navigation bar.
    'navigation' => array(
        'default' => array(
            array(
                'label' => 'Wizard',
                'id' => 'topnavbar-wizard',
                'route' => 'wizard',
                'action' => 'index',
                'text_domain' => 'wizard',
                'pages' => array(
                    array('label' => 'New backup', 'route' => 'wizard', 'action' => 'index', 'text_domain' => 'wizard'),
                    array('label' => 'New client', 'route' => 'wizard', 'action' => 'client', 'text_domain' => 'wizard'),
                    array('label' => 'Backup locations', 'route' => 'wizard', 'action' => 'storage', 'text_domain' => 'wizard'),
                    array('label' => 'Delete backup', 'route' => 'wizard', 'action' => 'delete', 'text_domain' => 'wizard'),
                ),
            ),
            // Separate "Users" entry: manage webui users and their levels.
            array(
                'label' => 'Users',
                'id' => 'topnavbar-wizard-users',
                'route' => 'wizard',
                'action' => 'users',
                'text_domain' => 'wizard',
            ),
        ),
    ),
);
