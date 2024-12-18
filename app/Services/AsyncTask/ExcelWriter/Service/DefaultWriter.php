<?php

namespace App\Services\AsyncTask\ExcelWriter\Service;

use Illuminate\Http\Response;
use League\Csv\Reader;
use League\Csv\Writer;

abstract class DefaultWriter
{
    protected $data;
    protected $filename;

    public function __construct($data, $filename)
    {
        $this->data = $data;
        $this->filename = $filename;
    }

    abstract protected function transform(): array;

    abstract protected function header(): array;

    public function download()
    {
        $writer = Writer::createFromString();
        $writer->insertOne($this->header());
        $writer->insertAll($this->transform($this->data));
        $writer->setOutputBOM(Reader::BOM_UTF8);

        return new Response($writer->getContent(), 200, [
            'Content-Encoding' => 'none',
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $this->filename . '"',
            'Content-Description' => 'File Transfer',
        ]);
    }

    public function file()
    {
        $writer = Writer::createFromString();
        $writer->insertOne($this->header());
        $writer->insertAll($this->transform($this->data));
        $writer->setOutputBOM(Reader::BOM_UTF8);

        file_put_contents(storage_path($this->filename), $writer->getContent());
    }

    public function toDataArray()
    {
        return $this->transform();
    }

    /**
     * 单独拿取表头
     * @return array
     */
    public function toHeaderArray()
    {
        return $this->header();
    }

    final public function hardcodeToStr($value)
    {
        //return '="' . $value . '"';
        return "\xEF\xBB\xBF" . $value;
    }
}
