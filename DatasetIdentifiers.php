<?php

/**
 * @file plugins/generic/datasetLink/DatasetIdentifiers.php
 *
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @brief Interpreta los identificadores de datasets escritos en el formulario.
 */

namespace APP\plugins\generic\datasetLink;

class DatasetIdentifiers
{
    /**
     * Separa el texto en líneas y normaliza cada una. Un DOI queda como
     * "10.xxxx/yyyy"; cualquier otro identificador debe ser una URL http(s).
     *
     * @return array{valid: string[], invalid: string[]}
     */
    public static function parse(?string $text): array
    {
        $valid = $invalid = [];
        foreach (preg_split('/\R/u', (string) $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $id = self::normalize($line);
            if ($id === null) {
                $invalid[] = $line;
            } elseif (!in_array(strtolower($id), array_map('strtolower', $valid))) {
                $valid[] = $id;
            }
        }
        return ['valid' => $valid, 'invalid' => $invalid];
    }

    public static function isDoi(string $id): bool
    {
        return (bool) preg_match('/^10\.\d{4,9}\/\S+$/', $id);
    }

    public static function url(string $id): string
    {
        if (!self::isDoi($id)) {
            return $id;
        }
        // Codifica los caracteres reservados del DOI, pero conserva las barras
        return 'https://doi.org/' . str_replace('%2F', '/', rawurlencode($id));
    }

    private static function normalize(string $line): ?string
    {
        $isDoiUrl = (bool) preg_match('/^https?:\/\/(dx\.)?doi\.org\//i', $line);
        $doi = preg_replace('/^(https?:\/\/(dx\.)?doi\.org\/|doi:\s*)/i', '', $line);
        if ($isDoiUrl) {
            $doi = rawurldecode($doi);
        }
        if (self::isDoi($doi)) {
            return $doi;
        }
        $isUrl = !$isDoiUrl
            && preg_match('/^https?:\/\//i', $line)
            && filter_var($line, FILTER_VALIDATE_URL);
        return $isUrl ? $line : null;
    }
}
