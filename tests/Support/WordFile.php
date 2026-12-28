<?php

namespace Tests\Support;

use DOMDocument;
use ZipArchive;

/** Opens the bytes of a .docx so a test can read its parts and text. */
final class WordFile
{
    /** @return array<string, string> the parts by name */
    public static function parts(string $file): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'word-test');
        file_put_contents($path, $file);
        $zip = new ZipArchive;
        expect($zip->open($path))->toBeTrue();
        $parts = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $parts[(string) $zip->getNameIndex($index)] = (string) $zip->getFromIndex($index);
        }

        $zip->close();
        unlink($path);

        return $parts;
    }

    public static function xml(string $part): DOMDocument
    {
        $xml = new DOMDocument;
        expect($xml->loadXML($part))->toBeTrue();

        return $xml;
    }

    /** @return list<string> the text of every paragraph that has one */
    public static function texts(string $document): array
    {
        $texts = [];

        foreach (self::xml($document)->getElementsByTagName('p') as $paragraph) {
            $texts[] = trim($paragraph->textContent);
        }

        return array_values(array_filter($texts, fn (string $text): bool => $text !== ''));
    }
}
