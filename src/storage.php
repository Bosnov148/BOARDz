<?php
declare(strict_types=1);

function supabase_storage_request(string $method, string $path, ?string $body = null, ?string $contentType = null): array
{
    $base = rtrim((string)getenv('SUPABASE_URL'), '/');
    $key = (string)getenv('SUPABASE_SERVICE_ROLE_KEY');
    if ($base === '' || $key === '') throw new RuntimeException('Supabase Storage environment variables are missing.');
    if (!function_exists('curl_init')) throw new RuntimeException('The PHP cURL extension is missing from this runtime.');
    $url = $base . '/storage/v1/' . ltrim($path, '/');
    $headers = ['Authorization: Bearer ' . $key, 'apikey: ' . $key];
    if ($contentType) $headers[] = 'Content-Type: ' . $contentType;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 8,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $response = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    unset($ch); // PHP 8.0+ releases CurlHandle objects automatically; the legacy close call is deprecated in PHP 8.5.
    if ($response === false) throw new RuntimeException('Storage request failed: ' . ($error ?: 'unknown cURL error'));
    $decoded = json_decode((string)$response, true);
    if ($status < 200 || $status >= 300) {
        error_log('BOARDz Storage API returned HTTP ' . $status . ': ' . substr((string)$response, 0, 500));
        throw new RuntimeException('Supabase Storage rejected the file operation (HTTP ' . $status . ').');
    }
    return is_array($decoded) ? $decoded : ['raw' => $response];
}

function upload_image_batch(array $specs, string $bucket): array
{
    if ($specs === []) return [];
    if (!function_exists('curl_multi_init')) throw new RuntimeException('The PHP cURL multi extension is missing from this runtime.');

    $base = rtrim((string)getenv('SUPABASE_URL'), '/');
    $key = (string)getenv('SUPABASE_SERVICE_ROLE_KEY');
    if ($base === '' || $key === '') throw new RuntimeException('Supabase Storage environment variables are missing.');

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $prepared = [];
    foreach ($specs as $spec) {
        $file = $spec['file'] ?? [];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new InvalidArgumentException('Every selected image must upload successfully.');
        if (($file['size'] ?? 0) < 1 || $file['size'] > 3 * 1024 * 1024) throw new InvalidArgumentException('Each image must be 3 MB or smaller.');
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) throw new InvalidArgumentException('Invalid uploaded file.');
        $mime = $finfo->file($tmp);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
        if (!is_string($mime) || !isset($extensions[$mime])) throw new InvalidArgumentException('Only genuine JPG and PNG images are accepted.');
        $contents = file_get_contents($tmp);
        if ($contents === false) throw new RuntimeException('Could not read uploaded image.');
        $folder = trim((string)($spec['folder'] ?? ''), '/');
        $object = ($folder !== '' ? $folder . '/' : '') . bin2hex(random_bytes(20)) . '.' . $extensions[$mime];
        $encoded = implode('/', array_map('rawurlencode', explode('/', $object)));
        $prepared[] = [
            'object' => $object,
            'url' => $base . '/storage/v1/object/' . rawurlencode($bucket) . '/' . $encoded,
            'mime' => $mime,
            'contents' => $contents,
        ];
    }

    $multi = curl_multi_init();
    $handles = [];
    foreach ($prepared as $index => $item) {
        $ch = curl_init($item['url']);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $key,
                'apikey: ' . $key,
                'Content-Type: ' . $item['mime'],
            ],
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_POSTFIELDS => $item['contents'],
        ]);
        curl_multi_add_handle($multi, $ch);
        $handles[$index] = $ch;
    }

    $running = null;
    do {
        $multiStatus = curl_multi_exec($multi, $running);
        if ($multiStatus !== CURLM_OK) break;
        if ($running > 0) {
            $selected = curl_multi_select($multi, 0.25);
            if ($selected === -1) usleep(100000);
        }
    } while ($running > 0 && $multiStatus === CURLM_OK);

    $objects = [];
    $failure = null;
    $failureDetails = [];
    foreach ($handles as $index => $ch) {
        $response = curl_multi_getcontent($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        if ($multiStatus !== CURLM_OK || $response === false || $status < 200 || $status >= 300) {
            $failure ??= 'Supabase Storage upload failed (HTTP ' . $status . '). ' . ($error !== '' ? $error : 'Check the Vercel function logs.');
            $bodyHint = is_string($response) ? trim(preg_replace('/\s+/', ' ', strip_tags($response)) ?? '') : '';
            if ($bodyHint !== '') $failureDetails[] = 'HTTP ' . $status . ' response: ' . substr($bodyHint, 0, 350);
        } else {
            $objects[$index] = $prepared[$index]['object'];
        }
        curl_multi_remove_handle($multi, $ch);
        $handles[$index] = null;
        unset($ch); // PHP 8.0+ releases CurlHandle objects automatically; the legacy close call is deprecated in PHP 8.5.
    }
    curl_multi_close($multi);

    if ($failure !== null) {
        foreach ($objects as $object) delete_storage_object($bucket, $object);
        error_log('BOARDz Storage batch upload failed: ' . $failure . ($failureDetails ? ' | ' . implode(' | ', $failureDetails) : ''));
        throw new RuntimeException('Supabase Storage rejected one or more uploaded images.');
    }
    ksort($objects);
    return array_values($objects);
}

function upload_image(array $file, string $bucket, string $folder): string
{
    $objects = upload_image_batch([['file' => $file, 'folder' => $folder]], $bucket);
    return $objects[0];
}

function signed_storage_url(string $bucket, string $object, int $ttl = 300): string
{
    $encoded = implode('/', array_map('rawurlencode', explode('/', $object)));
    $result = supabase_storage_request('POST', 'object/sign/' . rawurlencode($bucket) . '/' . $encoded, json_encode(['expiresIn' => $ttl]), 'application/json');
    $base = rtrim((string)getenv('SUPABASE_URL'), '/');
    $signed = $result['signedURL'] ?? $result['signedUrl'] ?? null;
    if (!is_string($signed)) throw new RuntimeException('Supabase did not return a signed URL.');
    return str_starts_with($signed, 'http') ? $signed : $base . '/storage/v1' . $signed;
}

function signed_storage_urls(array $specs, int $ttl = 300): array
{
    if ($specs === []) return [];
    if (!function_exists('curl_multi_init')) throw new RuntimeException('The PHP cURL multi extension is missing from this runtime.');
    $base = rtrim((string)getenv('SUPABASE_URL'), '/');
    $key = (string)getenv('SUPABASE_SERVICE_ROLE_KEY');
    if ($base === '' || $key === '') throw new RuntimeException('Supabase Storage environment variables are missing.');

    $multi = curl_multi_init();
    $handles = [];
    foreach ($specs as $index => $spec) {
        $bucket = (string)($spec['bucket'] ?? '');
        $object = (string)($spec['object'] ?? '');
        if ($bucket === '' || $object === '') { $handles[$index] = null; continue; }
        $encoded = implode('/', array_map('rawurlencode', explode('/', $object)));
        $url = $base . '/storage/v1/object/sign/' . rawurlencode($bucket) . '/' . $encoded;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $key,
                'apikey: ' . $key,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode(['expiresIn' => max(60, min(3600, $ttl))]),
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 6,
        ]);
        curl_multi_add_handle($multi, $ch);
        $handles[$index] = $ch;
    }

    $running = null;
    do {
        $multiStatus = curl_multi_exec($multi, $running);
        if ($multiStatus !== CURLM_OK) break;
        if ($running > 0) {
            $selected = curl_multi_select($multi, 0.25);
            if ($selected === -1) usleep(100000);
        }
    } while ($running > 0 && $multiStatus === CURLM_OK);

    $urls = [];
    foreach ($handles as $index => $ch) {
        if ($ch === null) { $urls[$index] = null; continue; }
        $response = curl_multi_getcontent($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $decoded = is_string($response) ? json_decode($response, true) : null;
        $signed = is_array($decoded) ? ($decoded['signedURL'] ?? $decoded['signedUrl'] ?? null) : null;
        if ($multiStatus !== CURLM_OK || $status < 200 || $status >= 300 || !is_string($signed)) {
            error_log('BOARDz Storage signed URL request failed with HTTP ' . $status . '.');
            $urls[$index] = null;
        } else {
            $urls[$index] = str_starts_with($signed, 'http') ? $signed : $base . '/storage/v1' . $signed;
        }
        curl_multi_remove_handle($multi, $ch);
        $handles[$index] = null;
        unset($ch); // PHP 8.0+ releases CurlHandle objects automatically; the legacy close call is deprecated in PHP 8.5.
    }
    curl_multi_close($multi);
    ksort($urls);
    return $urls;
}

function delete_storage_object(string $bucket, string $object): void
{
    $encoded = implode('/', array_map('rawurlencode', explode('/', $object)));
    try { supabase_storage_request('DELETE', 'object/' . rawurlencode($bucket) . '/' . $encoded); }
    catch (Throwable $e) { error_log('BOARDz cleanup failed for a Storage object: ' . $e->getMessage()); }
}
