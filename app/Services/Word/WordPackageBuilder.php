<?php

namespace App\Services\Word;

use RuntimeException;
use ZipArchive;

/** Packs the parts of a Word file (.docx is a zip of XML parts). */
final class WordPackageBuilder
{
    public const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";

    private const RELATIONS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @param  string  $document  the body part, without its XML declaration
     * @param  string  $styles  the styles part, without its XML declaration
     * @param  array{extension: string, bytes: string}|null  $picture  the letterhead, which the body names `rIdPicture`
     */
    public function build(string $document, string $styles, ?array $picture): string
    {
        $parts = [
            '[Content_Types].xml' => self::XML.$this->contentTypes(),
            '_rels/.rels' => self::XML.$this->relations(['rId1' => ['officeDocument', 'word/document.xml']]),
            'word/document.xml' => self::XML.$document,
            'word/styles.xml' => self::XML.$styles,
            'word/_rels/document.xml.rels' => self::XML.$this->relations([
                'rIdStyles' => ['styles', 'styles.xml'],
                ...($picture === null ? [] : ['rIdPicture' => ['image', 'media/letterhead.'.$picture['extension']]]),
            ]),
        ];

        if ($picture !== null) {
            $parts['word/media/letterhead.'.$picture['extension']] = $picture['bytes'];
        }

        return $this->zip($parts);
    }

    private function contentTypes(): string
    {
        $word = 'application/vnd.openxmlformats-officedocument.wordprocessingml.';

        return '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Default Extension="png" ContentType="image/png"/>'
            .'<Default Extension="jpeg" ContentType="image/jpeg"/>'
            .'<Override PartName="/word/document.xml" ContentType="'.$word.'document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="'.$word.'styles+xml"/>'
            .'</Types>';
    }

    /** @param  array<string, array{0: string, 1: string}>  $targets  by id: the kind and the path */
    private function relations(array $targets): string
    {
        $items = '';

        foreach ($targets as $id => [$kind, $path]) {
            $items .= sprintf('<Relationship Id="%s" Type="%s/%s" Target="%s"/>', $id, self::RELATIONS, $kind, $path);
        }

        return '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$items.'</Relationships>';
    }

    /**
     * ZipArchive only writes to a path: the file is private to the process and gone before the answer starts.
     *
     * @param  array<string, string>  $parts
     */
    private function zip(array $parts): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');

        if ($path === false) {
            throw new RuntimeException('Cannot create the temporary Word file.');
        }

        try {
            $zip = new ZipArchive;

            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot open the temporary Word file.');
            }

            foreach ($parts as $name => $content) {
                $zip->addFromString($name, $content);
            }

            if (! $zip->close()) {
                throw new RuntimeException('Cannot write the temporary Word file.');
            }

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }
}
