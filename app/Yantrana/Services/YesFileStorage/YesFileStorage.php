<?php
/**
 * WhatsJet
 *
 * This file is part of the WhatsJet software package developed and licensed by livelyworks.
 *
 * You must have a valid license to use this software.
 *
 * © 2024 - 2026 livelyworks. All rights reserved.
 * Redistribution or resale of this file, in whole or in part, is prohibited without prior written permission from the author.
 *
 * For support or inquiries, contact: contact@livelyworks.net
 *
 * @package     WhatsJet
 * @author      livelyworks <contact@livelyworks.net>
 * @copyright   Copyright (c) 2024 - 2026 livelyworks
 * @website     https://livelyworks.net
 */


namespace App\Yantrana\Services\YesFileStorage;

/**
 * YesFileStorage
 *
 * Angulara File Storage System based on Laravel Storage
 *
 *--------------------------------------------------------------------------- */

use Exception;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Storage;

/**
 * This YesAuthority class.
 *---------------------------------------------------------------- */
class YesFileStorage // extends Filesystem
{
    /*
        Store public routes
    */
    protected $storageInstance;

    /*
        Storage Path
    */
    protected $storagePath;

    /*
        Storage Mirror Methods
    */
    protected $mirrorMethods = [
        // used to copy an existing file to a new location on the disk
        // - copyFile($from, $to)
        'copyFile' => 'copy',
        // used to rename or move an existing file to a new location
        // - moveFile($from, $to)
        'moveFile' => 'move',
        // Get the mime-type of a given file.
        // - getMimeType($path)
        'getMimeType' => 'mimeType',
        // returns the UNIX timestamp of the last time the file was modified
        // - fileModifiedAt($path)
        'fileModifiedAt' => 'lastModified',
        // array of all the directories within a given directory
        // - getFiles($directory = null, $recursive = false)
        'getFiles' => 'files',
        // to get a list of all directories within a given directory and all of its sub-directories
        // - getAllFiles($directory = null)
        'getAllFiles' => 'allFiles',
        // array of all the directories within a given directory
        // - getFolders($directory = null, $recursive = false)
        'getFolders' => 'directories',
        // method to get a list of all directories within a given directory and all of its sub-directories
        // - getAllFolders($directory = null)
        'getAllFolders' => 'allDirectories',
        // will create the given directory, including any needed sub-directories
        // - createFolder($path)
        'createFolder' => 'makeDirectory',
        // may be used to remove a directory and all of its files
        // - deleteFolder($directory)
        'deleteFolder' => 'deleteDirectory',
        // accepts a single filename or an array of files to remove from the disk
        // - delete($path) or delete([$path])
        'deleteFile' => 'delete',
        // Write the contents of a file.
        // -  writeFile($path, $contents, $options = [])
        'writeFile' => 'put',
        // Get the contents of a file.
        // - getFile($path)
        'getFile' => 'get',
        // allow you to write to the beginning of a file
        // - filePrepend($path, $data, $separator = PHP_EOL)
        'filePrepend' => 'prepend',
        // allow you to write to the end of a file
        // - fileAppend($path, $data, $separator = PHP_EOL)
        'fileAppend' => 'append',
        //  visibility can be retrieved
        // - getFileAccessType($path)
        'getFileAccessType' => 'getVisibility',
        //  visibility can be set
        // - setFileAccessType($path, $visibility) // public or private
        'setFileAccessType' => 'setVisibility',
        'isExists' => 'exists',
        'getSize' => 'size',
        'getPath' => 'path'

    ];

    /**
     * Constructor
     *
     *
     * @return void
     *-----------------------------------------------------------------------*/
    public function __construct()
    {
        $this->storageInstance = Storage::disk();
    }

    /**
     * Call the methods from Storage
     *
     *
     * @return void
     *-----------------------------------------------------------------------*/
    public function __call($func, $params)
    {
        if (array_key_exists($func, $this->mirrorMethods)) {
            try {
                return call_user_func_array([
                    $this->storageInstance,
                    $this->mirrorMethods[$func],
                ], $params);
            } catch (\Throwable $e) {
                // Gracefully ignore ACL errors on S3-compatible providers (Supabase, Cloudflare R2)
                // where bucket visibility is controlled at the bucket level instead of object ACLs
                if ($func === 'setFileAccessType') {
                    return true;
                }
                // S3-compatible providers (Supabase, R2) throw UnableToCheckDirectoryExistence
                // on directories because directories are virtual prefixes, not real objects
                if ($func === 'isExists' || $func === 'createFolder') {
                    return true;
                }
                throw $e;
            }
        }

        $flipedMirrorMethods = array_flip($this->mirrorMethods);

        // mirror method suggetions
        if (array_key_exists($func, $flipedMirrorMethods)) {
            throw new Exception('Undefined method - '.$func.' instead use '.$flipedMirrorMethods[$func]);
        }

        // not registered method
        throw new Exception('Undefined method - '.$func, 2);
    }

    /**
     * Select Disk
     *
     * @return void
     *-----------------------------------------------------------------------*/
    public function on($selectDisk)
    {
        $this->storageInstance = Storage::disk($selectDisk);
        $getAdapter = $this->storageInstance->getAdapter();
        if (method_exists($getAdapter, 'disconnect')) {
            $getAdapter->disconnect();
        }

        if (method_exists($getAdapter, 'connect')) {
            $getAdapter->connect();
        }

        return $this;
    }

    /**
     * Store the uploaded file on the disk.
     *
     * @param  string  $path
     * @param  \Illuminate\Http\File|\Illuminate\Http\UploadedFile  $file
     * @param  array  $options
     * @return string|false
     */
    public function storeFile($path, $file, $options = [])
    {
        $lastItemOfPath = last(
            explode('/', $path)
        );
        if (str_contains($lastItemOfPath, '.')) {
            return $this->storeFileAs(str_replace('/'.$lastItemOfPath, '', $path), $file, $lastItemOfPath, $options);
        }

        if (!isset($options['ContentType']) && !isset($options['mimetype'])) {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (!$ext && is_object($file) && method_exists($file, 'getClientOriginalExtension')) {
                $ext = strtolower($file->getClientOriginalExtension());
            }
            $mimeMap = [
                'ogg' => 'audio/ogg',
                'oga' => 'audio/ogg',
                'opus' => 'audio/ogg',
                'mp3' => 'audio/mpeg',
                'm4a' => 'audio/mp4',
                'aac' => 'audio/aac',
                'amr' => 'audio/amr',
                'wav' => 'audio/wav',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                'mp4' => 'video/mp4',
                '3gp' => 'video/3gp',
                'pdf' => 'application/pdf',
            ];
            if (isset($mimeMap[$ext])) {
                $options['ContentType'] = $mimeMap[$ext];
                $options['mimetype'] = $mimeMap[$ext];
            }
        }

        $result = false;
        try {
            $rawContent = null;
            if (is_string($file)) {
                $filePath = $file;
                if (!file_exists($filePath) && file_exists(public_path($filePath))) {
                    $filePath = public_path($filePath);
                }
                if (file_exists($filePath)) {
                    $rawContent = file_get_contents($filePath);
                }
            } elseif ($file instanceof File || $file instanceof UploadedFile) {
                $realPath = $file->getRealPath();
                if ($realPath && file_exists($realPath)) {
                    $rawContent = file_get_contents($realPath);
                }
            }

            if ($rawContent !== null && strlen($rawContent) > 0) {
                $result = $this->storageInstance->put($path, $rawContent, $options);
                // Also ensure a local copy is saved so Chrome/browser streaming never fails
                try {
                    Storage::disk('public-media-storage')->put($path, $rawContent, $options);
                } catch (\Throwable $e) {}
            } else {
                \Illuminate\Support\Facades\Log::warning('storeFile: rawContent is empty, skipping 0-byte upload', ['path' => $path]);
                $result = false;
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('storeFile error: ' . $e->getMessage(), ['path' => $path]);
            $result = false;
        }

        return $result;
    }

    /**
     * Store the uploaded file on the disk with a given name.
     *
     * @param  string  $path
     * @param  \Illuminate\Http\File|\Illuminate\Http\UploadedFile  $file
     * @param  string  $name
     * @param  array  $options
     * @return string|false
     *-----------------------------------------------------------------------*/
    public function storeFileAs($path, $file, $name, $options = [])
    {
        $path = trim($path, '/');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mimeMap = [
            'ogg' => 'audio/ogg',
            'oga' => 'audio/ogg',
            'opus' => 'audio/ogg',
            'mp3' => 'audio/mpeg',
            'm4a' => 'audio/mp4',
            'aac' => 'audio/aac',
            'amr' => 'audio/amr',
            'wav' => 'audio/wav',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'mp4' => 'video/mp4',
            '3gp' => 'video/3gp',
            'pdf' => 'application/pdf',
        ];
        if (!isset($options['ContentType']) && !isset($options['mimetype'])) {
            if (isset($mimeMap[$ext])) {
                $options['ContentType'] = $mimeMap[$ext];
                $options['mimetype'] = $mimeMap[$ext];
            }
        }
        $result = false;
        $targetKey = $path . '/' . $name;
        $rawContent = null;
        try {
            if (is_string($file)) {
                $filePath = $file;
                if (!file_exists($filePath) && file_exists(public_path($filePath))) {
                    $filePath = public_path($filePath);
                }
                if (file_exists($filePath)) {
                    $rawContent = file_get_contents($filePath);
                }
            } elseif ($file instanceof File || $file instanceof UploadedFile) {
                $realPath = $file->getRealPath();
                if ($realPath && file_exists($realPath)) {
                    $rawContent = file_get_contents($realPath);
                }
            }

            if ($rawContent !== null && strlen($rawContent) > 0) {
                $result = $this->storageInstance->put($targetKey, $rawContent, $options);
                if (!$result && !empty($options)) {
                    $result = $this->storageInstance->put($targetKey, $rawContent);
                }
                if (!$result) {
                    $defaultDisk = config('filesystems.default');
                    $keyPreview = substr((string) config("filesystems.disks.{$defaultDisk}.key"), 0, 6);
                    $s3Error = 'unknown';
                    try {
                        if (method_exists($this->storageInstance, 'getClient')) {
                            $this->storageInstance->getClient()->putObject([
                                'Bucket' => config("filesystems.disks.{$defaultDisk}.bucket"),
                                'Key' => $targetKey,
                                'Body' => $rawContent,
                                'ContentType' => $options['ContentType'] ?? 'application/octet-stream',
                            ]);
                            $result = true;
                        }
                    } catch (\Throwable $s3Ex) {
                        $s3Error = $s3Ex->getMessage();
                    }
                    if (!$result) {
                        error_log("YesFileStorage storeFileAs returned false: key={$targetKey}, disk={$defaultDisk}, keyPrefix={$keyPreview}, endpoint=" . config("filesystems.disks.{$defaultDisk}.endpoint") . ", bucket=" . config("filesystems.disks.{$defaultDisk}.bucket") . " | S3Error={$s3Error}");
                    }
                }
                // Also ensure a local copy is saved so Chrome/browser streaming never fails
                try {
                    Storage::disk('public-media-storage')->put($targetKey, $rawContent, $options);
                } catch (\Throwable $e) {}
            } else {
                error_log("YesFileStorage storeFileAs empty rawContent: path={$path}, name={$name}");
                \Illuminate\Support\Facades\Log::warning('storeFileAs: rawContent is empty, skipping 0-byte upload', [
                    'path' => $path,
                    'name' => $name,
                    'file' => is_string($file) ? $file : get_class($file),
                ]);
                $result = false;
            }
        } catch (\Throwable $e) {
            error_log('YesFileStorage storeFileAs exception: ' . $e->getMessage() . " | key={$targetKey}");
            \Illuminate\Support\Facades\Log::error('storeFileAs error: ' . $e->getMessage(), [
                'path' => $path,
                'name' => $name,
                'file' => is_string($file) ? $file : get_class($file),
            ]);
            $result = false;
        }

        return $result;
    }

    /**
     * Determine if a file not exists
     * then Copy a file to a new location.
     *
     * @param  string  $from
     * @param  string  $to
     * @return bool
     */
    public function copyIfNotExist($from, $to)
    {
        if (! $this->storageInstance->exists($to)) {
            return $this->storageInstance->copy($from, $to);
        }

        return false;
    }

    /**
     * Get the contents of a file if exists.
     *
     * @param  string  $path
     * @return string|bool
     */
    public function getFileIfExists($path)
    {
        try {
            if ($this->storageInstance->exists($path)) {
                return $this->storageInstance->get($path);
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * Get the URL for the file at the given path.
     *
     * @param  string  $path
     * @return string
     */
    public function getUrl($path)
    {
        if ($this->storageInstance->exists($path)) {
            return $this->storageInstance->url($path);
        }

        return null;
    }

    /**
     * Get the URL for the file by key.
     *
     * @param  string  $path
     * @return string
     */
    public function getUrlByKey($key, $dynamicItems = null, $filename = '')
    {
        return $this->getUrl(
            getPathByKey($key, $dynamicItems).($filename ? '/'.$filename : '')
        );
    }

    /**
     * Get a temporary URL for the file at the given path.
     *
     * @param  string  $path
     * @param  \DateTimeInterface / number $expiration
     * @return string|bool
     */
    public function getTempUrl($path, $expiration = 5, array $options = [])
    {
        if (is_numeric($expiration)) {
            $expiration = now()->addMinutes($expiration);
        }

        if ($this->storageInstance->exists($path)) {
            return $this->storageInstance->temporaryUrl($path, $expiration, $options);
        }

        return null;
    }

    /**
     * Get a temporary URL for the file at the given path.
     *
     * @param  string  $path
     * @param  \DateTimeInterface / number $expiration
     * @return string|bool
     */
    public function getTempUrlByKey($key, $dynamicItems = null, $filename = '', $expiration = 5, array $options = [])
    {
        return $this->getTempUrl(
            getPathByKey($key, $dynamicItems).($filename ? '/'.$filename : ''),
            $expiration,
            $options
        );
    }

    /**
     * Create a streamed download response for a given file.
     *
     * @param  string  $path
     * @param  string|null  $name
     * @param  array|null  $headers
     * @return \Symfony\Component\HttpFoundation\StreamedResponse | false if file not exists
     */
    public function downloadFile($path, $name = null, array $headers = [])
    {
        // check if file exists
        if ($this->storageInstance->exists($path)) {
            // check if has extension
            if ($name and ! str_contains($name, '.')) {
                // grab the extension
                $extension = $this->extension($path);
                // if extension found append it
                if ($extension) {
                    $name = $name.'.'.$extension;
                }
            }

            // call for download
            return $this->storageInstance->download($path, $name, $headers);
        }

        return false;
    }

    /**
     * Get the file size of a given file.
     *
     * @param  string  $path
     * @return int|string
     */
    public function getSize($path, bool $formatted = true)
    {
        $fileSize = $this->storageInstance->size($path);
        if ($formatted) {
            $fileSize = $this->formatSizeUnits($fileSize);
        }

        return $fileSize;
    }

    /**
     * Extract the file extension from a file path.
     *
     * @param  string  $path
     * @return string
     */
    public function extension($path)
    {
        return pathinfo($path, PATHINFO_EXTENSION);
    }

    public function getStoragePath($path = '')
    {
        try {
            return $this->storageInstance->path($path);
        } catch (\Throwable $e) {
            return public_path($path);
        }
    }

    /**
     * Units conversion
     *
     * @param  string  $path
     * @return string
     */
    // Snippet from PHP Share: http://www.phpshare.org
    // https://stackoverflow.com/questions/5501427/php-filesize-mb-kb-conversion
    public function formatSizeUnits($bytes)
    {
        if ($bytes >= 1073741824) {
            $bytes = number_format($bytes / 1073741824, 2).' GB';
        } elseif ($bytes >= 1048576) {
            $bytes = number_format($bytes / 1048576, 2).' MB';
        } elseif ($bytes >= 1024) {
            $bytes = number_format($bytes / 1024, 2).' KB';
        } elseif ($bytes > 1) {
            $bytes = $bytes.' bytes';
        } elseif ($bytes == 1) {
            $bytes = $bytes.' byte';
        } else {
            $bytes = '0 bytes';
        }

        return $bytes;
    }
}
