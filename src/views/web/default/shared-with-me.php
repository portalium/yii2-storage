<?php

use portalium\storage\Module;
use portalium\storage\models\StorageShare;
use portalium\theme\widgets\Panel;
use portalium\theme\widgets\Html;
use portalium\theme\widgets\GridView;
use yii\helpers\Url;

/**
 * Shared With Me View
 * @var $this yii\web\View
 * @var $dataProvider portalium\data\ActiveDataProvider StorageShare models shared with current user
 * @var $stats array counts over all shares: total, files, folders, expired
 */

$this->title = Module::t('Shared With Me');
$this->params['breadcrumbs'][] = ['label' => Module::t('Storage'), 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;

$item = function (StorageShare $share) {
    if ($share->id_storage) {
        return [
            'type' => Module::t('File'),
            'icon' => 'fa-file',
            'name' => $share->storage ? $share->storage->title : Module::t('Deleted File'),
            'url' => $share->storage ? Url::to(['/storage/default/get-file', 'id' => $share->storage->id_storage]) : '#',
            'exists' => $share->storage !== null,
        ];
    }
    if ($share->id_directory) {
        return [
            'type' => Module::t('Folder'),
            'icon' => 'fa-folder',
            'name' => $share->directory ? $share->directory->name : Module::t('Deleted Folder'),
            'url' => $share->directory ? Url::to(['/storage/default/index', 'id_directory' => $share->directory->id_directory]) : '#',
            'exists' => $share->directory !== null,
        ];
    }

    return [
        'type' => Module::t('Full Storage'),
        'icon' => 'fa-database',
        'name' => Module::t('Full Storage of {user}', ['user' => $share->owner ? $share->owner->username : Module::t('Unknown')]),
        'url' => Url::to(['/storage/default/index']),
        'exists' => true,
    ];
};
$header = function ($icon, $label) {
    return Html::tag('i', '', ['class' => 'fa ' . $icon . ' me-1']) . $label;
};
$permissionBadge = [
    Module::t('Manage') => 'bg-danger',
    Module::t('Edit') => 'bg-warning',
    Module::t('View') => 'bg-info',
];
$withIcon = [
    StorageShare::TYPE_USER => 'fa-user',
    StorageShare::TYPE_WORKSPACE => 'fa-users',
    StorageShare::TYPE_LINK => 'fa-link',
];
?>

<?php Panel::begin([
    'title' => Html::tag('i', '', ['class' => 'fa fa-share-alt me-2']) . $this->title,
    'icon' => 'share-alt',
]); ?>

<?php if ($stats['total'] == 0): ?>
    <?= Html::beginTag('div', ['class' => 'alert alert-info text-center']) ?>
        <?= Html::tag('i', '', ['class' => 'fa fa-info-circle fa-3x mb-3']) ?>
        <?= Html::tag('h5', Module::t('No items shared with you yet'), ['class' => 'mb-2']) ?>
        <?= Html::tag('p', Module::t('When someone shares files or folders with you, they will appear here.'), ['class' => 'text-muted mb-0']) ?>
    <?= Html::endTag('div') ?>
<?php else: ?>
    <?= GridView::widget([
        'dataProvider' => $dataProvider,
        'tableOptions' => ['class' => 'table table-hover align-middle'],
        'rowOptions' => function (StorageShare $share) {
            return ['class' => $share->isExpired() ? 'text-muted' : ''];
        },
        'columns' => [
            [
                'header' => $header('fa-cube', Module::t('Type')),
                'format' => 'raw',
                'value' => function (StorageShare $share) use ($item) {
                    $it = $item($share);
                    return Html::tag('span', Html::tag('i', '', ['class' => 'fa ' . $it['icon'] . ' me-1']) . $it['type'], ['class' => 'badge bg-secondary']);
                },
            ],
            [
                'header' => $header('fa-file', Module::t('Name')),
                'format' => 'raw',
                'value' => function (StorageShare $share) use ($item) {
                    $it = $item($share);
                    $label = Html::tag('i', '', ['class' => 'fa ' . $it['icon'] . ' me-1']) . Html::encode($it['name']);
                    $html = $it['exists'] && !$share->isExpired()
                        ? Html::a($label, $it['url'], ['target' => '_blank'])
                        : Html::tag('span', $label, ['class' => 'text-muted']);
                    if ($share->isExpired()) {
                        $html .= Html::tag('span', Module::t('Expired'), ['class' => 'badge bg-danger ms-2']);
                    }
                    return $html;
                },
            ],
            [
                'header' => $header('fa-user', Module::t('Shared By')),
                'value' => function (StorageShare $share) {
                    return $share->owner ? $share->owner->username : Module::t('Unknown');
                },
            ],
            [
                'header' => $header('fa-users', Module::t('Shared With')),
                'format' => 'raw',
                'value' => function (StorageShare $share) use ($withIcon) {
                    $icon = isset($withIcon[$share->shared_with_type])
                        ? Html::tag('i', '', ['class' => 'fa ' . $withIcon[$share->shared_with_type] . ' me-1'])
                        : '';
                    return $icon . Html::encode($share->getSharedWithName());
                },
            ],
            [
                'header' => $header('fa-key', Module::t('Permission')),
                'format' => 'raw',
                'value' => function (StorageShare $share) use ($permissionBadge) {
                    $permission = $share->getPermissionLabel();
                    return Html::tag('span', $permission, ['class' => 'badge ' . ($permissionBadge[$permission] ?? 'bg-secondary')]);
                },
            ],
            [
                'header' => $header('fa-calendar', Module::t('Shared Date')),
                'value' => function (StorageShare $share) {
                    return Yii::$app->formatter->asDatetime($share->date_create, 'medium');
                },
            ],
            [
                'header' => $header('fa-clock-o', Module::t('Expires')),
                'format' => 'raw',
                'value' => function (StorageShare $share) {
                    if (!$share->expires_at) {
                        return Html::tag('span', Module::t('Never'), ['class' => 'text-muted']);
                    }
                    $expiresAt = Yii::$app->formatter->asDatetime($share->expires_at, 'medium');
                    return $share->isExpired() ? Html::tag('span', $expiresAt, ['class' => 'text-danger']) : $expiresAt;
                },
            ],
            [
                'header' => Module::t('Actions'),
                'headerOptions' => ['class' => 'text-end'],
                'contentOptions' => ['class' => 'text-end'],
                'format' => 'raw',
                'value' => function (StorageShare $share) use ($item) {
                    $it = $item($share);
                    if (!$it['exists'] || $share->isExpired()) {
                        return '';
                    }
                    return Html::a('', $it['url'], [
                        'class' => 'fa fa-external-link btn btn-sm btn-info',
                        'title' => Module::t('Open'),
                        'target' => '_blank',
                    ]);
                },
            ],
        ],
    ]) ?>

    <?= Html::beginTag('div', ['class' => 'row mt-4']) ?>
        <?php foreach (
            [
                ['total', Module::t('Total Shares'), 'text-primary'],
                ['files', Module::t('Files'), 'text-success'],
                ['folders', Module::t('Folders'), 'text-warning'],
                ['expired', Module::t('Expired'), 'text-danger'],
            ] as [$key, $label, $color]
        ) : ?>
            <?= Html::beginTag('div', ['class' => 'col-md-3 col-6']) ?>
                <?= Html::beginTag('div', ['class' => 'card border-0 shadow-sm']) ?>
                    <?= Html::beginTag('div', ['class' => 'card-body text-center']) ?>
                        <?= Html::tag('h3', $stats[$key], ['class' => 'mb-0 ' . $color]) ?>
                        <?= Html::tag('small', $label, ['class' => 'text-muted']) ?>
                    <?= Html::endTag('div') ?>
                <?= Html::endTag('div') ?>
            <?= Html::endTag('div') ?>
        <?php endforeach; ?>
    <?= Html::endTag('div') ?>
<?php endif; ?>

<?php Panel::end(); ?>
