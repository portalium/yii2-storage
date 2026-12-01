<?php

namespace portalium\storage\widgets;

use Yii;
use portalium\widgets\Pjax;
use yii\helpers\Url;
use portalium\storage\Module;
use portalium\storage\models\Storage;
use portalium\theme\widgets\Html;
use portalium\theme\widgets\InputWidget;
use portalium\data\ActiveDataProvider;

use portalium\storage\bundles\StorageAsset;
use portalium\storage\bundles\IconAsset;
use portalium\storage\helpers\StorageQueryService;
use portalium\storage\helpers\StorageFileServer;

class FilePicker extends InputWidget
{
    public $dataProvider;
    public $multiple = 0;
    public $isJson = 1;
    public $callbackName = null;
    public $manage = false;
    public $fileExtensions = null;
    public $allowedExtensions = null;
    public $attributes = ['id_storage'];
    public $isPicker = true;
    public $allowFolderSelection = false;
    public $showPreview = true;

    public function init(): void
    {
        parent::init();
        Yii::$app->view->registerJs('$.pjax.defaults.timeout = 30000;');

        $this->multiple = $this->options['multiple'] ?? $this->multiple;
        $this->isJson = $this->options['isJson'] ?? $this->isJson;
        $this->callbackName = $this->options['callbackName'] ?? $this->callbackName;
        $this->fileExtensions = $this->options['fileExtensions'] ?? $this->fileExtensions;
        $this->allowedExtensions = $this->options['allowedExtensions'] ?? $this->allowedExtensions;
        $this->isPicker = $this->options['isPicker'] ?? $this->isPicker;
        $this->allowFolderSelection = $this->options['allowFolderSelection'] ?? $this->allowFolderSelection;
        $this->showPreview = $this->options['showPreview'] ?? $this->showPreview;

        if (isset($this->options['attributes'])) {
            $this->attributes = $this->options['attributes'];
        } elseif (isset($_GET['attributes'])) {
            $this->attributes = is_string($_GET['attributes']) ?
                explode(',', $_GET['attributes']) : $_GET['attributes'];
        } elseif (isset($_POST['attributes'])) {
            $this->attributes = is_string($_POST['attributes']) ?
                explode(',', $_POST['attributes']) : $_POST['attributes'];
        }

        if (!is_array($this->attributes)) {
            $this->attributes = [$this->attributes];
        }

        $this->attributes = array_filter($this->attributes, function ($attr) {
            return !empty(trim($attr));
        });

        if (empty($this->attributes)) {
            $this->attributes = ['id_storage'];
        }
    }

    public function run()
    {
        \portalium\storage\bundles\FilePickerAsset::register($this->view);

        $query = Storage::find();

        if (is_array($this->fileExtensions) && !empty($this->fileExtensions)) {
            $orConditions = ['or'];
            foreach ($this->fileExtensions as $extension) {
                $orConditions[] = ['like', 'name', $extension];
            }
            $query->andWhere($orConditions);
        }

        $this->dataProvider = new ActiveDataProvider([
            'query' => $query,
        ]);

        if ($this->hasModel()) {
            echo Html::activeHiddenInput($this->model, $this->attribute, $this->options);
        }

        $realAttribute = $this->attribute;

        if (preg_match('/\](\w+)$/', $this->attribute ?? '', $matches)) {
            $realAttribute = $matches[1];
        } elseif (preg_match('/^(\w+)/', $this->attribute ?? '', $matches)) {
            $realAttribute = $matches[1];
        }

        $value = $this->hasModel() ? ($this->model->{$realAttribute} ?? '') : ($this->value ?? '');
        $value = is_scalar($value) ? (string) $value : json_encode($value);
        $decoded = json_decode($value, true);
        $idStorage = '';

        if ($this->multiple && is_array($decoded)) {
            $first = reset($decoded);
            $idStorage = is_array($first) ? ($first['id_storage'] ?? '') : $first;
        } elseif (!empty($decoded)) {
            $idStorage = is_array($decoded) ? ($decoded['id_storage'] ?? '') : $decoded;
        }
        
        echo Html::hiddenInput('preview-file-' . $this->options['id'], $value, ['id' => 'preview-file-' . $this->options['id']]);

        $files = $this->resolveSelectedFiles($value);

        echo Html::beginTag('div', [
            'class' => 'file-picker-field' . (empty($files) ? ' is-empty' : ''),
            'id' => 'file-picker-field-' . $this->options['id'],
            'data-widget-id' => $this->options['id'],
            'data-multiple' => $this->multiple ? '1' : '0',
            'data-is-json' => $this->isJson ? '1' : '0',
            'data-preview' => $this->showPreview ? '1' : '0',
            'data-clearable' => $this->hasModel() ? '1' : '0',
        ]);

        echo Html::tag('div', Html::tag('i', '', ['class' => 'fa fa-file-o']) . ' ' . Module::t('No file chosen'), [
            'class' => 'file-picker-empty',
        ]);

        $fileItems = '';
        foreach ($files as $file) {
            $fileItems .= $this->renderSelectedFile($file);
        }
        echo Html::tag('div', $fileItems, ['class' => 'file-picker-files']);

        echo Html::button('<span class="btn-text">' . Module::t(empty($files) ? 'Select File' : 'Change') . '</span>', [
            'class' => 'btn btn-sm file-picker-select ' . (empty($files) ? 'btn-success' : 'btn-warning'),
            'data-allowed-extensions' => json_encode($this->allowedExtensions ?? []),
            'data-file-extensions' => json_encode(array_values(StorageQueryService::normalizeFileExtensions($this->fileExtensions))),
            'onclick' => 'handleFilePickerClick(this, "' . $this->options['id'] . '", "' . $idStorage . '", ' . ($this->multiple ? 'true' : 'false') . ', ' . ($this->isJson ? 'true' : 'false') . ', "' . ($this->callbackName ?? '') . '", ' . ($this->isPicker ? 'true' : 'false') . ', ' . json_encode($this->attributes) . ', ' . json_encode($this->allowedExtensions ?? []) . ', ' . ($this->allowFolderSelection ? 'true' : 'false') . ')'
        ]);

        echo Html::endTag('div');

        $modalHtml = $this->render('@portalium/storage/views/web/default/_filePreviewModal');

        if (empty($this->view->params['storageFilePreviewModalRegistered'])) {
            $this->view->params['storageFilePreviewModalRegistered'] = true;

            $js = '(function(){'
                . 'if (!document.getElementById("file-preview-modal") && !window._storageFilePreviewModalRegistered) {'
                . 'window._storageFilePreviewModalRegistered = true;'
                . 'document.body.insertAdjacentHTML("beforeend", ' . json_encode($modalHtml) . ');'
                . '}'
                . '})();';

            $this->view->registerJs($js, \yii\web\View::POS_END);
        }

        // Register assets needed by the modal content
        StorageAsset::register($this->view);
        IconAsset::register($this->view);

        $this->registerJsScript();
    }

    /**
     * Turns the field value into the list of picked items shown under the field.
     * The value may be a JSON object/list, a bare id or a comma separated list of ids.
     *
     * @param string $value
     * @return array[] each item: id, resolved, previewable, title, icon, missing
     */
    protected function resolveSelectedFiles(string $value): array
    {
        if (trim($value) === '' || $value === 'null' || $value === '[]') {
            return [];
        }

        $decoded = json_decode($value, true);
        if ($decoded === null) {
            $decoded = $this->multiple ? explode(',', $value) : $value;
        }

        $isList = is_array($decoded) && array_keys($decoded) === range(0, count($decoded) - 1);
        $items = $isList ? $decoded : [$decoded];

        $result = [];
        $ids = [];
        foreach ($items as $item) {
            if (is_array($item) && isset($item['id_directory'])) {
                $result[] = [
                    'id' => (int) $item['id_directory'],
                    'resolved' => true,
                    'previewable' => false,
                    'title' => (string) ($item['name'] ?? ''),
                    'icon' => 'fa fa-folder file-icon',
                    'missing' => false,
                ];
                continue;
            }
            $id = is_array($item) ? ($item['id_storage'] ?? null) : $item;
            if (is_numeric($id) && (int) $id > 0) {
                $ids[] = (int) $id;
                $result[] = ['id' => (int) $id, 'resolved' => false];
            } elseif (is_array($item) && (!empty($item['title']) || !empty($item['name']))) {
                $result[] = [
                    'id' => 0,
                    'resolved' => true,
                    'previewable' => false,
                    'title' => (string) ($item['title'] ?? $item['name']),
                    'icon' => 'fa fa-file file-icon',
                    'missing' => false,
                ];
            }
        }

        if (empty($result)) {
            return [[
                'id' => 0,
                'resolved' => true,
                'previewable' => false,
                'title' => mb_strimwidth($value, 0, 40, '…'),
                'icon' => 'fa fa-file file-icon',
                'missing' => true,
            ]];
        }

        if (empty($ids)) {
            return $result;
        }

        $visibleFiles = $this->findVisibleFiles($ids);

        foreach ($result as $key => $item) {
            if ($item['resolved']) {
                continue;
            }
            $file = $visibleFiles[$item['id']] ?? null;
            $result[$key] += [
                'title' => $file['title'] ?? '',
                'icon' => $file['icon'] ?? 'fa fa-file file-icon',
                'missing' => $file === null,
                'previewable' => $file !== null && empty($file['folder']),
            ];
        }

        return $result;
    }

    /**
     * Title and icon of the files and folders the current user may open, keyed by id_storage.
     * Folders live in the same table, so a bare id is looked up whatever it points to.
     * A missing record and a file the user cannot open look the same: neither name is shown.
     *
     * @param int[] $ids
     * @return array<int, array{title: string, icon: string, folder?: bool}>
     */
    protected function findVisibleFiles(array $ids): array
    {
        $files = [];
        foreach (Storage::find()->where(['id_storage' => $ids])->all() as $record) {
            if (!StorageFileServer::canView($record)) {
                continue;
            }
            $folder = $record->type === Storage::TYPE_DIRECTORY;
            $files[(int) $record->id_storage] = [
                'title' => (string) ($record->title ?: $record->name),
                'icon' => $folder ? 'fa fa-folder file-icon' : $record->getIconClass(),
                'folder' => $folder,
            ];
        }

        return $files;
    }

    protected function renderSelectedFile(array $file): string
    {
        $title = $file['title'] !== '' ? $file['title'] : '#' . $file['id'];

        $html = Html::tag('i', '', ['class' => $file['icon'] . ' file-picker-file-icon']);
        $html .= Html::tag('span', Html::encode($title), [
            'class' => 'file-picker-file-name',
            'title' => $file['missing'] ? Module::t('File not found!') : $title,
        ]);

        if ($this->showPreview && $file['previewable']) {
            $html .= Html::button(Html::tag('i', '', ['class' => 'fa fa-eye']), [
                'class' => 'btn btn-sm btn-info file-picker-file-preview',
                'title' => Module::t('Preview File'),
                'aria-label' => Module::t('Preview File'),
            ]);
        }

        if ($this->hasModel()) {
            $html .= Html::button(Html::tag('i', '', ['class' => 'fa fa-times']), [
                'class' => 'btn btn-sm btn-danger file-picker-file-remove',
                'title' => Module::t('Remove'),
                'aria-label' => Module::t('Remove'),
            ]);
        }

        return Html::tag('div', $html, [
            'class' => 'file-picker-file' . ($file['missing'] ? ' is-missing' : ''),
            'data-picked-id' => $file['id'],
        ]);
    }

    protected function registerJsScript()
    {
        $config = [
            'urls' => [
                'getFileAttributes' => Url::to(['/storage/default/get-file-attributes']),
                'downloadFile' => Url::to(['/storage/default/download-file']),
                'copyFile' => Url::to(['/storage/default/copy-file']),
                'deleteFile' => Url::to(['/storage/default/delete-file']),
                'deleteFolder' => Url::to(['/storage/default/delete-folder']),
                'pickerModal' => Url::to(['/storage/default/picker-modal']),
                'pickerContent' => Url::to(['/storage/default/picker-content']),
                'index' => Url::to(['/storage/default/index']),
            ],
            't' => [
                'error' => Module::t('Error'),
                'close' => Module::t('Close'),
                'fileMissing' => Module::t('The file record exists but the file could not be found on the server.'),
                'fileLoadFailed' => Module::t('File could not be loaded.'),
                'fileLoadError' => Module::t('An error occurred while loading the file.'),
                'listLoadError' => Module::t('The file list could not be loaded, please try again.'),
                'sessionExpired' => Module::t('Your session may have expired, please refresh the page.'),
                'confirmDeleteFile' => Module::t('Are you sure you want to delete it?'),
                'confirmDeleteFolder' => Module::t('Are you sure you want to delete the folder?'),
                'openingShare' => Module::t('Opening the share screen...'),
                'selectFile' => Module::t('Select File'),
                'change' => Module::t('Change'),
                'previewFile' => Module::t('Preview File'),
                'remove' => Module::t('Remove'),
            ],
        ];

        $this->view->registerJs(
            'window.FilePickerConfig = ' . json_encode($config) . ';'
            . 'window.fileExtensions = ' . json_encode($this->fileExtensions ?? []) . ';'
            . 'window.isPicker = ' . ($this->isPicker ? 'true' : 'false') . ';'
            . 'window.allowFolderSelection = ' . ($this->allowFolderSelection ? 'true' : 'false') . ';',
            \yii\web\View::POS_BEGIN
        );
    }
}
