<?php

use portalium\storage\Module;
use portalium\storage\models\StorageShare;
use portalium\theme\widgets\GridView;
use portalium\theme\widgets\Html;
use yii\helpers\Url;

/**
 * Shares Table Partial View
 * @var $this yii\web\View
 * @var $dataProvider portalium\data\ActiveDataProvider StorageShare models of one tab
 * @var $type string - 'file', 'directory', or 'storage'
 */

$item = function (StorageShare $share) use ($type) {
    if ($type === 'file' && $share->storage) {
        return [
            'name' => $share->storage->title,
            'icon' => 'fa-file',
            'url' => Url::to(['/storage/default/get-file', 'id' => $share->storage->id_storage]),
            'exists' => true,
        ];
    }
    if ($type === 'directory' && $share->directory) {
        return [
            'name' => $share->directory->name,
            'icon' => 'fa-folder',
            'url' => Url::to(['/storage/default/index', 'id_directory' => $share->directory->id_directory]),
            'exists' => true,
        ];
    }
    if ($type === 'storage') {
        return ['name' => Module::t('Full Storage'), 'icon' => 'fa-database', 'url' => Url::to(['/storage/default/index']), 'exists' => true];
    }

    return ['name' => Module::t('Deleted Item'), 'icon' => 'fa-times', 'url' => '#', 'exists' => false];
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

<?= GridView::widget([
    'dataProvider' => $dataProvider,
    'tableOptions' => ['class' => 'table table-hover align-middle'],
    'rowOptions' => function (StorageShare $share) {
        $muted = $share->is_active != 1 || $share->isExpired();
        return ['class' => $muted ? 'text-muted' : '', 'data-share-id' => $share->id_share];
    },
    'columns' => [
        [
            'header' => $header('fa-file', Module::t('Item')),
            'format' => 'raw',
            'value' => function (StorageShare $share) use ($item) {
                $it = $item($share);
                if (!$it['exists']) {
                    return Html::tag('span', Html::tag('i', '', ['class' => 'fa ' . $it['icon'] . ' me-2 text-danger']) . Html::encode($it['name']), ['class' => 'text-muted']);
                }
                return Html::a(Html::tag('i', '', ['class' => 'fa ' . $it['icon'] . ' me-2']) . Html::encode($it['name']), $it['url'], ['target' => '_blank']);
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
            'header' => $header('fa-check', Module::t('Status')),
            'format' => 'raw',
            'value' => function (StorageShare $share) {
                if ($share->is_active == 1 && !$share->isExpired()) {
                    return Html::tag('span', Module::t('Active'), ['class' => 'badge bg-success']);
                }
                if ($share->isExpired()) {
                    return Html::tag('span', Module::t('Expired'), ['class' => 'badge bg-danger']);
                }
                return Html::tag('span', Module::t('Revoked'), ['class' => 'badge bg-secondary']);
            },
        ],
        [
            'header' => Module::t('Actions'),
            'headerOptions' => ['class' => 'text-end'],
            'contentOptions' => ['class' => 'text-end'],
            'format' => 'raw',
            'value' => function (StorageShare $share) use ($item) {
                $it = $item($share);
                $isActive = $share->is_active == 1;
                $open = $it['exists'] && $isActive && !$share->isExpired();
                $html = '';
                if ($share->shared_with_type === StorageShare::TYPE_LINK && $open) {
                    $shareUrl = Url::to(['/storage/default/view-share', 'token' => $share->share_token], true);
                    $html .= Html::button('', [
                        'class' => 'fa fa-copy btn btn-sm btn-info',
                        'title' => Module::t('Copy Link'),
                        'onclick' => 'copyShareLinkUrl(' . json_encode($shareUrl) . ', this)',
                    ]);
                }
                if ($open) {
                    $html .= Html::a('', $it['url'], [
                        'class' => 'fa fa-external-link btn btn-sm btn-info',
                        'title' => Module::t('Open'),
                        'target' => '_blank',
                    ]);
                }
                if ($isActive) {
                    $html .= Html::button('', [
                        'class' => 'fa fa-times btn btn-sm btn-danger',
                        'title' => Module::t('Revoke Share'),
                        'onclick' => "revokeShareConfirm({$share->id_share})",
                    ]);
                }
                return $html;
            },
        ],
    ],
]) ?>

<?php
// Pre-compute translated strings for use in JS
$jsMsgs = json_encode([
    'copied'       => Module::t('Link copied to clipboard!'),
    'copyFailed'   => Module::t('Failed to copy link'),
    'confirmRevoke'=> Module::t('Are you sure you want to revoke this share?'),
    'revoked'      => Module::t('Revoked'),
    'revokeFailed' => Module::t('Failed to revoke share!'),
    'error'        => Module::t('An error occurred'),
]);
$csrfParam = json_encode(\Yii::$app->request->csrfParam);
$csrfToken = json_encode(\Yii::$app->request->csrfToken);
$revokeUrl  = json_encode(\yii\helpers\Url::to(['/storage/default/revoke-share']));
?>
<?php $this->registerJs(<<<JS
(function() {
    var msgs = {$jsMsgs};
    var csrfParam = {$csrfParam};
    var csrfToken = {$csrfToken};
    var revokeUrl  = {$revokeUrl};

    window.copyShareLinkUrl = function(url, btn) {
        function onCopied() {
            if (btn) {
                var orig = btn.className;
                btn.classList.remove('btn-info');
                btn.classList.add('btn-success', 'fa-check');
                btn.classList.remove('fa-copy');
                setTimeout(function() {
                    btn.className = orig;
                }, 2000);
            }
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(url).then(onCopied).catch(function() {
                fallbackCopy(url, onCopied);
            });
        } else {
            fallbackCopy(url, onCopied);
        }
    };

    function fallbackCopy(text, onCopied) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.left = '-9999px';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        try { document.execCommand('copy'); if (onCopied) onCopied(); }
        catch(e) { alert(msgs.copyFailed); }
        finally { document.body.removeChild(ta); }
    }

    window.revokeShareConfirm = function(shareId) {
        if (!confirm(msgs.confirmRevoke)) return;
        var postData = {};
        postData[csrfParam] = csrfToken;
        postData.id = shareId;
        $.ajax({
            url: revokeUrl,
            type: 'POST',
            data: postData,
            success: function(response) {
                if (response.success) {
                    var row = $('[data-share-id="' + shareId + '"]');
                    row.addClass('text-muted');
                    row.find('.badge.bg-success').removeClass('bg-success').addClass('bg-secondary').text(msgs.revoked);
                    row.find('.btn-danger').remove();
                    row.find('.fa-copy').closest('button').remove();
                } else {
                    alert(response.message || msgs.revokeFailed);
                }
            },
            error: function() { alert(msgs.error); }
        });
    };
})();
JS
); ?>
