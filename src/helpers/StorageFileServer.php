<?php

namespace portalium\storage\helpers;

use Yii;
use portalium\base\Event;
use portalium\storage\components\TokenAccessEvent;
use portalium\storage\Module;
use portalium\storage\models\Storage;
use portalium\storage\models\StorageShare;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\ServerErrorHttpException;

/**
 * Handles file & folder serving (download / stream) for both web and API controllers.
 *
 * Usage:
 *   return StorageFileServer::serve($model, $options);
 *
 * Options (all optional):
 *   - thumb        bool   Serve thumbnail instead of original (files only)
 *   - appToken     string App API key for app-level auth bypass
 *   - permPrefix   string RBAC prefix, e.g. 'storageWebDefault' or 'storageApiDefault'
 */
class StorageFileServer
{
    /**
     * Serve a Storage record (file or directory) as an HTTP response.
     *
     * @param Storage $model
     * @param array   $options
     * @return \yii\web\Response
     * @throws NotFoundHttpException
     * @throws ForbiddenHttpException
     * @throws ServerErrorHttpException
     */
    public static function serve(Storage $model, array $options = [])
    {
        return $model->isDirectory()
            ? self::serveFolder($model, $options)
            : self::serveFile($model, $options);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Directory → ZIP
    // ─────────────────────────────────────────────────────────────────────────

    private static function serveFolder(Storage $folder, array $options)
    {
        $permPrefix = $options['permPrefix'] ?? 'storageWebDefault';
        $appToken   = $options['appToken'] ?? null;

        $canAccess = Yii::$app->user->can($permPrefix . 'DownloadFile')
            || Yii::$app->workspace->can('storage', $permPrefix . 'DownloadFile', ['model' => $folder])
            || $folder->id_user === Yii::$app->user->id
            || StorageShare::hasAccess(Yii::$app->user->id, null, $folder, StorageShare::PERMISSION_VIEW)
            || self::tokenGrants($appToken, $folder);

        if (!$canAccess) {
            throw new ForbiddenHttpException(Module::t('You do not have permission to access this folder.'));
        }

        // The session lock would otherwise hold every other request of this user while the ZIP is built.
        Yii::$app->session->close();

        try {
            $tmpZip = StorageZipHelper::buildZip($folder);
        } catch (\RuntimeException $e) {
            throw new ServerErrorHttpException($e->getMessage());
        }

        $zipName = preg_replace('/[^\w\-.]/', '_', $folder->name) . '.zip';

        Yii::$app->response->on(\yii\web\Response::EVENT_AFTER_SEND, function () use ($tmpZip) {
            @unlink($tmpZip);
        });

        Yii::$app->session->close();

        Yii::$app->response->headers->set('X-Content-Type-Options', 'nosniff');

        return Yii::$app->response->sendFile($tmpZip, $zipName, [
            'mimeType' => 'application/zip',
            'inline'   => false,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // File → stream
    // ─────────────────────────────────────────────────────────────────────────

    private static function serveFile(Storage $file, array $options)
    {
        $thumb      = $options['thumb'] ?? false;
        $permPrefix = $options['permPrefix'] ?? 'storageWebDefault';
        $appToken   = $options['appToken'] ?? null;

        if (!self::canView($file, $permPrefix, $appToken)) {
            throw new ForbiddenHttpException(Module::t('You do not have permission to access this file.'));
        }

        // Resolved first: a workspace provider reads the active workspace from the session.
        $provider = $file->getProvider();

        // Nothing below reads or writes the session. Closing it here releases the session lock before the bytes are
        // fetched from a remote provider; held until sendFile(), it made a page's images load one at a time.
        Yii::$app->session->close();

        if ($thumb) {
            // Generating a thumbnail means several provider round trips
            // (exists, download, upload) and used to happen while the browser
            // waited, costing 10-16s per image on a remote provider and
            // filling the connection pool on a listing. Nothing is generated
            // here any more: a ready thumbnail is served, otherwise the record
            // falls back to its original. Missing thumbnails are produced
            // out of band by `storage/thumbnail/generate`.
            if (!empty($file->thumbnail)) {
                $serveKey   = $file->thumbnail;
                $serveTitle = 'thumb_' . $file->title;
            } else {
                $serveKey   = $file->name;
                $serveTitle = $file->title;
            }
        } else {
            $serveKey   = $file->name;
            $serveTitle = $file->title;
        }

        // Answered before touching the provider: a cached browser otherwise
        // costs a download from the bucket just to be told nothing changed.
        $etag = '"' . md5($serveKey) . '"';

        if (Yii::$app->request->headers->get('If-None-Match') === $etag) {
            Yii::$app->response->setStatusCode(304);
            Yii::$app->session->close();

            return Yii::$app->response;
        }

        // Providers may be remote, so the bytes are pulled to a local path that
        // sendFile() can stream; temporary copies are removed after the response.
        $isTemporary = false;
        $servePath   = $provider->localCopy($serveKey, $isTemporary);

        if ($servePath === false || !file_exists($servePath)) {
            throw new NotFoundHttpException(Module::t('The requested file does not exist.'));
        }

        if ($isTemporary) {
            Yii::$app->response->on(\yii\web\Response::EVENT_AFTER_SEND, function () use ($servePath) {
                @unlink($servePath);
            });
        }

        $ext      = strtolower(pathinfo($serveKey, PATHINFO_EXTENSION));
        $response = Yii::$app->response;

        // The browser must not guess a type other than the one sent (an uploaded .txt rendered as HTML).
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $servePath);
        finfo_close($finfo);

        if ($mimeType === 'application/pdf') {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'self'");
            $response->headers->set('Content-Disposition', 'inline; filename="' . $serveTitle . '.pdf"');
            $response->headers->set('Cache-Control', 'public, max-age=3600');
            Yii::$app->session->close();
            return $response->sendFile($servePath, $serveTitle . '.pdf');
        }

        if (strpos($mimeType, 'image/') === 0) {
            $response->headers->set('Access-Control-Allow-Origin', '*');
            $response->headers->set('Access-Control-Allow-Methods', 'GET, OPTIONS');
            $response->headers->set('Cross-Origin-Resource-Policy', 'cross-origin');

            // A stored file keeps its name for life, so the bytes behind this
            // URL never change; without this every listing re-fetches each
            // thumbnail from the provider.
            $response->headers->set('Cache-Control', 'private, max-age=604800');
            $response->headers->set('ETag', $etag);
        }

        Yii::$app->session->close();
        return $response->sendFile($servePath, $serveTitle . '.' . $ext);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Internals
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Whether the current user (or the given app key) may read this file: public files, the
     * GetFile permission on the record, a view share, or a token a module grants (tokenGrants).
     */
    public static function canView(Storage $file, string $permPrefix = 'storageWebDefault', ?string $appToken = null): bool
    {
        return (int) $file->access === Storage::ACCESS_PUBLIC
            || Yii::$app->user->can($permPrefix . 'GetFile', ['model' => $file])
            || Yii::$app->user->can($permPrefix . 'GetFileOwn', ['model' => $file])
            || Yii::$app->workspace->can('storage', $permPrefix . 'GetFile', ['model' => $file])
            || StorageShare::hasAccess(Yii::$app->user->id, $file, null, StorageShare::PERMISSION_VIEW)
            || self::tokenGrants($appToken, $file);
    }

    /**
     * Whether a non-user token (an app key, for instance) may read the item. Storage decides nothing
     * itself: the modules that know the token answer Module::EVENT_TOKEN_ACCESS.
     */
    public static function tokenGrants(?string $token, Storage $item): bool
    {
        return self::tokenAccess($token, $item)->granted;
    }

    /**
     * Asks the modules about a non-user token; with $item null, only whether they recognize it.
     */
    public static function tokenAccess(?string $token, ?Storage $item = null): TokenAccessEvent
    {
        $event = new TokenAccessEvent(['token' => $token, 'item' => $item]);
        if ($token === null || $token === '') {
            return $event;
        }
        Event::trigger(array_filter(Yii::$app->getModules(), 'is_object'), Module::EVENT_TOKEN_ACCESS, $event);

        return $event;
    }
}
