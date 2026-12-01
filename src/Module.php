<?php

namespace portalium\storage;
use portalium\base\Event;
use portalium\storage\components\TriggerActions;

class Module extends \portalium\base\Module
{
    const EVENT_BEFORE_DELETE = 'storage-before-delete';

    public const EVENT_TOKEN_ACCESS = 'storage-token-access';

    public $apiRules = [
        [
            'class' => 'yii\rest\UrlRule',
            'controller' => [
                'storage/default',
            ],
            'pluralize' => false,
            'extraPatterns' => [
                'POST upload' => 'upload',
                'POST get-file' => 'get-file',
                'POST {id}' => 'update',
            ],
        ],
    ];
    public static $tablePrefix = 'storage_';

    public static $name = 'Storage';

    public static $icon = 'hdd-o';
    public static $supportWorkspace = true;
    public static function moduleInit()
    {
        self::registerTranslation('storage','@portalium/storage/messages',[
            'storage' => 'storage.php',
        ]);
    }

    public function getMenuItems()
    {
        $menuItems = [
            [
                [
                    'menu' => 'web',
                    'type' => 'action',
                    'route' => '/storage/default/index',
                ],
                [
                    'menu' => 'web',
                    'type' => 'action',
                    'route' => '/storage/default/manage',
                ],
                [
                    'menu' => 'web',
                    'type' => 'action',
                    'route' => '/storage/default/shared-with-me',
                ],
                [
                    'menu' => 'web',
                    'type' => 'action',
                    'route' => '/storage/default/my-shares',
                ],
                [
                    'menu' => 'web',
                    'type' => 'action',
                    'route' => '/storage/provider/index',
                ],
                [
                    'menu' => 'web',
                    'type' => 'action',
                    'route' => '/storage/provider/manage',
                ]
            ],
        ];
        return $menuItems;
    }

    public static function t($message, array $params = [])
    {
        return parent::coreT('storage', $message, $params);
    }

    public function registerEvents()
    {
        Event::on($this::className(), \portalium\workspace\Module::EVENT_ROLE_UPDATE_AFTER, [new TriggerActions(), 'onWorkspaceAvailableRoleUpdateAfter']);

        Event::on($this::className(), \portalium\workspace\Module::EVENT_USER_CREATE_AFTER, [new TriggerActions(), 'onWorkspaceUserCreateAfter']);

        Event::on($this::className(), \portalium\user\Module::EVENT_USER_DELETE_BEFORE, [new TriggerActions(), 'onUserDeleteBefore']);
    }
}