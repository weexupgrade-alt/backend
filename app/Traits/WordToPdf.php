<?php

namespace App\Traits;

use App\FileStorage;
use zgldh\QiniuStorage\QiniuStorage;
use Qiniu\Storage\UploadManager;

trait WordToPdf
{
    protected $templatePath = null;

    protected function setTemplate($path)
    {
        $this->templatePath = $path;
    }

    protected function initSettings()
    {
        \PhpOffice\PhpWord\Settings::setPdfRendererPath(config('pdf.converter_path'));
        \PhpOffice\PhpWord\Settings::setPdfRendererName(config('pdf.converter_name'));
    }

    public function wordToPdf($replaces, $filename)
    {
        $this->initSettings();

        $storage = storage_path('manifests/' . $filename);
        $processor = new \PhpOffice\PhpWord\TemplateProcessor(public_path($this->templatePath));

        foreach ($replaces as $key => $value) {
            $processor->setValue($key, $value);
        }

        $processor->saveAs($storage . '.docx');

        $temp = \PhpOffice\PhpWord\IOFactory::load($storage . '.docx');
        $pdfWriter = \PhpOffice\PhpWord\IOFactory::createWriter($temp, 'PDF');
        $pdfWriter->save($storage . '.pdf', true);
        @unlink($storage . '.docx');

        $disk = FileStorage::disk('oss');
        $token = $disk->uploadToken();
        $uploadMgr = new UploadManager();
        list($res, $err) = $uploadMgr->putFile($token, ($filename . '.pdf'), ($storage . '.pdf'));

        return FileStorage::disk('oss')->downloadUrl($res['key'])->__toString();
    }
}
