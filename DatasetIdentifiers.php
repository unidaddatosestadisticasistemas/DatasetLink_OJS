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
    /** Tiempo máximo (segundos) por identificador antes de darlo por inalcanzable */
    private const RESOLVE_TIMEOUT = 5;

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

    /**
     * De identificadores ya válidos en formato (parse()['valid']), separa los que
     * efectivamente resuelven (el DOI está registrado / la URL responde) de los
     * que no. Las verificaciones se hacen en paralelo para que varias líneas no
     * sumen un timeout cada una sobre el guardado.
     *
     * @param string[] $ids
     * @return array{reachable: string[], unreachable: string[]}
     */
    public static function checkReachable(array $ids): array
    {
        if (!$ids || !function_exists('curl_multi_init')) {
            // Sin curl no se puede verificar: no se bloquea el guardado por eso
            return ['reachable' => $ids, 'unreachable' => []];
        }

        $statuses = self::fetchStatuses($ids);

        // 403/429/503 suelen ser un bloqueo anti-bot o límite de tasa del repositorio
        // ante varias peticiones simultáneas al mismo host, no un recurso ausente: se
        // reintenta en serie (no en paralelo) tras una breve espera antes de descartarlo.
        foreach ($statuses as $id => $status) {
            if (in_array($status, [403, 429, 503, 0], true)) {
                usleep(300000);
                $statuses[$id] = self::getStatusFallback(self::url($id));
            }
        }

        $reachable = $unreachable = [];
        foreach ($statuses as $id => $status) {
            if ($status >= 200 && $status < 400) {
                $reachable[] = $id;
            } else {
                $unreachable[] = $id;
            }
        }

        return ['reachable' => $reachable, 'unreachable' => $unreachable];
    }

    /** @param string[] $ids @return array<string, int> estado HTTP por identificador */
    private static function fetchStatuses(array $ids): array
    {
        $multi = curl_multi_init();
        $handles = [];
        foreach ($ids as $id) {
            $ch = curl_init(self::url($id));
            curl_setopt_array($ch, [
                CURLOPT_NOBODY => true, // HEAD: solo interesa que el recurso exista
                CURLOPT_FOLLOWLOCATION => true, // doi.org y acortadores redirigen al recurso final
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => self::RESOLVE_TIMEOUT,
                CURLOPT_CONNECTTIMEOUT => self::RESOLVE_TIMEOUT,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT => 'OJS-DatasetLink/1.0 (+verificacion de dataset al guardar)',
            ]);
            curl_multi_add_handle($multi, $ch);
            $handles[$id] = $ch;
        }

        $running = null;
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi);
        } while ($running > 0);

        $statuses = [];
        foreach ($handles as $id => $ch) {
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            // Algunos repositorios rechazan HEAD (405/501): se reintenta con un GET liviano
            if (in_array($status, [405, 501], true)) {
                $status = self::getStatusFallback(self::url($id));
            }
            $statuses[$id] = $status;
            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);
        }
        curl_multi_close($multi);

        return $statuses;
    }

    private static function getStatusFallback(string $url): int
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => self::RESOLVE_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => self::RESOLVE_TIMEOUT,
            CURLOPT_RANGE => '0-0', // pide solo el primer byte: no trae el archivo completo
            CURLOPT_RETURNTRANSFER => true,
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $status;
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
