<?php

namespace pkpudev\components\uploader;

use League\Flysystem\FilesystemOperator;
use yii\base\Component;
use yii\db\ActiveRecordInterface;
use yii\web\ServerErrorHttpException;
use yii\web\UploadedFile;

class FileUploader extends Component
{
    /**
     * @var string Ex: /document/ipp_attachment
     */
    public $targetDir;
    /**
     * @var string Ex: Lampiran IPP
     */
    public $type;
    /**
     * Penyimpanan tujuan. Salah satu dari:
     * - League\Flysystem\FilesystemOperator (flysystem 2/3);
     * - objek dengan method getFilesystem() yang mengembalikan FilesystemOperator (mis. komponen Yii pembungkus);
     * - komponen lama creocoder\flysystem\Filesystem (flysystem 1, memakai putStream()/has()).
     *
     * @var FilesystemOperator|object
     */
    public $fileSystem;
    /**
     * @var bool
     */
    public $isOneInstance = true;
    /**
     * @var ActiveRecordInterface
     */
    protected $model;
    /**
     * @var string
     */
    protected $attribute;
    /**
     * @var UploadedFile[]
     */
    protected $files;
    /**
     * @var bool
     */
    protected $isValid = false;

    /**
     * @param ActiveRecordInterface $model
     * @param string $attribute
     * @param bool $isOneInstance
     */
    public function __construct(ActiveRecordInterface $model, $attribute, $isOneInstance=true)
    {
        $this->model         = $model;
        $this->attribute     = $attribute;
        $this->isOneInstance = $isOneInstance;

        if ($this->isOneInstance) {
            $file = UploadedFile::getInstance($this->model, $this->attribute);
            $this->files = [$file];
            $this->isValid = $file instanceof UploadedFile;
        } else {
            $this->files = UploadedFile::getInstances($this->model, $this->attribute);
            $this->files = $this->validateArray($this->files);
            $this->isValid = is_array($this->files) && ($this->files[0] instanceof UploadedFile);
        }
    }

    public function setFiles($files)
    {
        $this->files = $this->validateArray($files);
        $this->isValid = is_array($this->files) && ($this->files[0] instanceof UploadedFile);
    }

    protected function validateArray($array)
    {
        return array_filter($array, function ($f) { 
            return $f instanceof UploadedFile;
        });
    }

    /**
     * @return bool Is valid file uploaded
     */
    public function getIsValid()
    {
        return $this->isValid;
    }

    /**
     * @param string $prefix
     * @param FileModelInterface $fileModel
     */
    public function upload($prefix, FileModelInterface $fileModel)
    {
        // Or maybe throw Exception
        if (!$this->isValid || empty($this->targetDir)) {
            throw new \yii\base\InvalidConfigException("Error Init FileUploader, {$this->attribute}");
        }

        $retval = false;
        foreach ($this->files as $uploaded) {
            if ($uploaded->error != UPLOAD_ERR_OK) continue;

            $stream = fopen($uploaded->tempName, 'r');
            $filename = "{$prefix}_{$uploaded->name}";
            $fullpath = "{$this->targetDir}/{$filename}";
            try {
                $stored = $this->store($fullpath, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if ($retval = $stored) {
                $retval = $fileModel->saveFile($uploaded, $filename, $this->targetDir, $this->type);
            } else {
                throw new ServerErrorHttpException("Gagal menyimpan file", 500);
            }
        }
        return $retval;
    }

    /**
     * Tulis (atau timpa) file lalu pastikan file itu ada.
     *
     * @param string $path
     * @param resource $stream
     * @return bool
     */
    protected function store($path, $stream)
    {
        $fs = $this->fileSystem;
        if (!$fs instanceof FilesystemOperator && is_object($fs) && method_exists($fs, 'getFilesystem')) {
            $fs = $fs->getFilesystem();
        }

        if ($fs instanceof FilesystemOperator) {
            // flysystem 2/3: writeStream menimpa file yang ada dan melempar exception bila gagal
            $fs->writeStream($path, $stream);

            return $fs->fileExists($path);
        }

        // flysystem 1 (creocoder\flysystem\Filesystem): putStream = tulis atau perbarui
        $fs->putStream($path, $stream);

        return (bool) $fs->has($path);
    }
}
