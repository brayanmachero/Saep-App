<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class OneDriveService
{
    private string $tenantId;
    private string $clientId;
    private string $clientSecret;
    private string $sharepointHost;
    private string $sharepointSite;
    private string $rootFolder;
    private ?array $lastError = null;

    /**
     * Detalle del último upload: ['ok' => bool, 'item_id' => ?string, 'status' => ?int, 'error' => ?string, 'path' => ?string]
     */
    public array $lastUploadResult = [];

    public function __construct()
    {
        $config = config('services.microsoft_graph');
        $this->tenantId       = $config['tenant_id'] ?? '';
        $this->clientId       = $config['client_id'] ?? '';
        $this->clientSecret   = $config['client_secret'] ?? '';
        $this->sharepointHost = $config['sharepoint_host'] ?? '';
        $this->sharepointSite = $config['sharepoint_site'] ?? '';
        $this->rootFolder     = $config['root_folder'] ?? 'Actas Vehiculos';
    }

    /**
     * Verificar que el servicio esté configurado.
     */
    public function isConfigured(): bool
    {
        return $this->tenantId && $this->clientId && $this->clientSecret
            && $this->sharepointHost && $this->sharepointSite;
    }

    public function getLastError(): ?array
    {
        return $this->lastError;
    }

    /**
     * Obtener token de acceso via Client Credentials flow (OAuth2).
     */
    private function getAccessToken(): ?string
    {
        $cacheKey = 'msgraph_access_token';

        return Cache::remember($cacheKey, 3000, function () {
            $response = Http::asForm()->post(
                "https://login.microsoftonline.com/{$this->tenantId}/oauth2/v2.0/token",
                [
                    'client_id'     => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'scope'         => 'https://graph.microsoft.com/.default',
                    'grant_type'    => 'client_credentials',
                ]
            );

            if ($response->failed()) {
                Log::error('SharePoint: Error obteniendo token', [
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                return null;
            }

            return $response->json('access_token');
        });
    }

    /**
     * Obtener el Site ID de SharePoint (se cachea indefinidamente).
     */
    private function getSiteId(): ?string
    {
        $cacheKey = 'msgraph_sharepoint_site_id';

        return Cache::rememberForever($cacheKey, function () {
            $token = $this->getAccessToken();
            if (!$token) {
                return null;
            }

            // GET /sites/{hostname}:/sites/{sitePath}
            $url = "https://graph.microsoft.com/v1.0/sites/{$this->sharepointHost}:/sites/{$this->sharepointSite}";

            $response = Http::withToken($token)->get($url);

            if ($response->failed()) {
                Log::error('SharePoint: Error obteniendo Site ID', [
                    'url'    => $url,
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                return null;
            }

            $siteId = $response->json('id');
            Log::info('SharePoint: Site ID obtenido', ['siteId' => $siteId]);
            return $siteId;
        });
    }

    /**
     * Subir un archivo al SharePoint del sitio configurado.
     *
     * @param string $content     Contenido binario del archivo (p.ej. PDF)
     * @param string $remotePath  Ruta relativa dentro del rootFolder (p.ej. "CGVC-41/Entrega_2026-03-30.pdf")
     * @param string $contentType Tipo MIME del archivo
     * @param bool   $absolute    Si true, remotePath es ruta absoluta desde la raíz del drive (no antepone rootFolder)
     * @return bool
     */
    public function uploadFile(string $content, string $remotePath, string $contentType = 'application/pdf', bool $absolute = false): bool
    {
        $this->lastError = null;
        $this->lastUploadResult = ['ok' => false, 'item_id' => null, 'status' => null, 'error' => null, 'path' => $remotePath];

        if (!$this->isConfigured()) {
            $this->recordUploadError('SharePoint: Servicio no configurado, se omite subida');
            return false;
        }

        $token = $this->getAccessToken();
        if (!$token) {
            $this->recordUploadError('SharePoint: No se pudo obtener token de acceso');
            return false;
        }

        $siteId = $this->getSiteId();
        if (!$siteId) {
            $this->recordUploadError('SharePoint: No se pudo resolver Site ID');
            return false;
        }

        // Construir ruta completa: rootFolder/remotePath (o absoluta si se indica)
        $fullPath = $absolute ? ltrim($remotePath, '/') : $this->rootFolder . '/' . ltrim($remotePath, '/');
        $fullPath = $this->sanitizePath($fullPath);
        $this->lastUploadResult['path'] = $fullPath;

        return $this->uploadToSiteId($token, $siteId, $fullPath, $content, $contentType, 'SharePoint');
    }

    /**
     * Upload session para archivos > 4MB.
     */
    private function uploadLargeFile(string $token, string $siteId, string $fullPath, string $content, string $contentType): bool
    {
        $url = $this->driveRootUrl($siteId, $fullPath, ':/createUploadSession');

        $session = Http::withToken($token)->post($url, [
            'item' => ['@microsoft.graph.conflictBehavior' => 'replace'],
        ]);

        if ($session->failed()) {
            $this->recordUploadError('SharePoint: Error creando upload session', [
                'path'   => $fullPath,
                'status' => $session->status(),
                'body'   => $session->body(),
            ]);
            return false;
        }

        $uploadUrl = $session->json('uploadUrl');
        $fileSize = strlen($content);
        $chunkSize = 3276800; // 3.125 MB por chunk
        $finalItemId = null;

        for ($offset = 0; $offset < $fileSize; $offset += $chunkSize) {
            $chunk = substr($content, $offset, $chunkSize);
            $end = min($offset + $chunkSize, $fileSize) - 1;

            $response = Http::withHeaders([
                'Content-Length' => strlen($chunk),
                'Content-Range'  => "bytes {$offset}-{$end}/{$fileSize}",
            ])->withBody($chunk, $contentType)->put($uploadUrl);

            if ($response->failed() && $response->status() !== 202) {
                $this->recordUploadError('SharePoint: Error en chunk upload', [
                    'path'   => $fullPath,
                    'offset' => $offset,
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                $this->lastUploadResult['status'] = $response->status();
                $this->lastUploadResult['error'] = 'Error chunk offset=' . $offset . ': HTTP ' . $response->status();
                return false;
            }
            // Último chunk devuelve el item creado/actualizado
            $maybeId = $response->json('id');
            if ($maybeId) $finalItemId = $maybeId;
        }

        Log::info('SharePoint: Archivo grande subido exitosamente', ['path' => $fullPath, 'size' => $fileSize]);
        $this->lastUploadResult['ok']      = true;
        $this->lastUploadResult['item_id'] = $finalItemId;
        $this->lastUploadResult['status']  = 200;
        return true;
    }

    /**
     * Obtener el Site ID de un sitio SharePoint específico (cacheado por nombre de sitio).
     */
    private function getSiteIdForSite(string $siteName): ?string
    {
        $cacheKey = 'msgraph_sharepoint_site_id_' . $siteName;

        return Cache::rememberForever($cacheKey, function () use ($siteName) {
            $token = $this->getAccessToken();
            if (!$token) {
                return null;
            }

            $url = "https://graph.microsoft.com/v1.0/sites/{$this->sharepointHost}:/sites/{$siteName}";
            $response = Http::withToken($token)->get($url);

            if ($response->failed()) {
                Log::error('SharePoint: Error obteniendo Site ID para ' . $siteName, [
                    'url'    => $url,
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                return null;
            }

            $siteId = $response->json('id');
            Log::info('SharePoint: Site ID obtenido para ' . $siteName, ['siteId' => $siteId]);
            return $siteId;
        });
    }

    /**
     * Subir archivo a un sitio SharePoint específico (distinto al configurado por defecto).
     * La ruta es relativa a la raíz del drive del sitio.
     */
    public function getFileMetadataForSite(string $site, string $remotePath): ?array
    {
        $token = $this->getAccessToken();
        $siteId = $this->getSiteIdForSite($site);
        if (!$token || !$siteId) throw new \RuntimeException('SharePoint no está disponible para verificar archivos.');
        $path = implode('/', array_map('rawurlencode', explode('/', $this->sanitizePath($remotePath))));
        $response = Http::withToken($token)->timeout(30)->get("https://graph.microsoft.com/v1.0/sites/{$siteId}/drive/root:/{$path}");
        if ($response->status() === 404) return null;
        $response->throw();
        return $response->json();
    }

    public function uploadFileToSite(string $site, string $content, string $remotePath, string $contentType = 'application/pdf'): bool
    {
        $this->lastError = null;
        $this->lastUploadResult = ['ok' => false, 'item_id' => null, 'status' => null, 'error' => null, 'path' => $remotePath];

        if (!$this->isConfigured()) {
            $this->recordUploadError('SharePoint: Servicio no configurado, se omite subida');
            return false;
        }

        $token = $this->getAccessToken();
        if (!$token) {
            $this->recordUploadError('SharePoint: No se pudo obtener token de acceso');
            return false;
        }

        $siteId = $this->getSiteIdForSite($site);
        if (!$siteId) {
            $this->recordUploadError('SharePoint: No se pudo resolver Site ID para ' . $site);
            return false;
        }

        $fullPath = $this->sanitizePath($remotePath);
        $this->lastUploadResult['path'] = $fullPath;
        return $this->uploadToSiteId($token, $siteId, $fullPath, $content, $contentType, 'SharePoint ' . $site);
    }

    /**
     * Elimina un archivo de un sitio SharePoint. Un 404 se considera exitoso:
     * el resultado deseado (que ya no esté en la carpeta principal) ya se cumple.
     */
    public function deleteFileFromSite(string $site, string $remotePath): bool
    {
        $this->lastError = null;

        if (! $this->isConfigured()) {
            $this->recordUploadError('SharePoint: Servicio no configurado para eliminar archivo', ['path' => $remotePath]);

            return false;
        }

        $token = $this->getAccessToken();
        $siteId = $this->getSiteIdForSite($site);
        if (! $token || ! $siteId) {
            $this->recordUploadError('SharePoint: No se pudo preparar eliminación de archivo', ['path' => $remotePath]);

            return false;
        }

        $fullPath = $this->sanitizePath($remotePath);
        $response = Http::withToken($token)->delete($this->driveRootUrl($siteId, $fullPath));

        if ($response->successful() || $response->status() === 404) {
            Log::info('SharePoint: Ficha principal anterior retirada', ['path' => $fullPath, 'status' => $response->status()]);

            return true;
        }

        $this->recordUploadError('SharePoint: Error eliminando archivo', [
            'path' => $fullPath,
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        return false;
    }

    /**
     * Obtener URL web de un archivo o carpeta en un sitio SharePoint especifico.
     */
    public function getItemWebUrlForSite(string $site, string $remotePath): ?string
    {
        $this->lastError = null;

        if (!$this->isConfigured()) {
            return null;
        }

        $token = $this->getAccessToken();
        if (!$token) {
            return null;
        }

        $siteId = $this->getSiteIdForSite($site);
        if (!$siteId) {
            return null;
        }

        $fullPath = $this->sanitizePath($remotePath);
        $response = Http::withToken($token)->get($this->driveRootUrl($siteId, $fullPath));

        if ($response->successful()) {
            return $response->json('webUrl');
        }

        if ($response->status() !== 404) {
            $this->recordUploadError('SharePoint: Error obteniendo URL web', [
                'path' => $fullPath,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        }

        return null;
    }

    /**
     * Descarga un archivo del sitio SharePoint configurado por defecto.
     * La ruta es relativa a rootFolder salvo que $absolute sea true.
     */
    public function downloadFile(string $remotePath, bool $absolute = false): ?string
    {
        $this->lastError = null;

        if (! $this->isConfigured()) {
            $this->recordUploadError('SharePoint: Servicio no configurado para descargar archivo', ['path' => $remotePath]);

            return null;
        }

        $token = $this->getAccessToken();
        $siteId = $this->getSiteId();
        if (! $token || ! $siteId) {
            $this->recordUploadError('SharePoint: No se pudo preparar la descarga del archivo', ['path' => $remotePath]);

            return null;
        }

        $fullPath = $absolute ? ltrim($remotePath, '/') : $this->rootFolder.'/'.ltrim($remotePath, '/');
        $fullPath = $this->sanitizePath($fullPath);
        $response = Http::withToken($token)->get($this->driveRootUrl($siteId, $fullPath, ':/content'));

        if ($response->successful()) {
            return $response->body();
        }

        $this->recordUploadError('SharePoint: Error descargando archivo', [
            'path' => $fullPath,
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        return null;
    }

    /**
     * Sanitizar ruta para SharePoint (remover caracteres inválidos).
     */
    /** Read a verified PDF by immutable Graph item ID; never persists its contents. */
    public function readArchiveFicha(string $site, string $itemId): ?array
    {
        if (!$this->isConfigured() || !$token = $this->getAccessToken()) return null;
        if (!$siteId = $this->getSiteIdForSite($site)) return null;
        $response = Http::withToken($token)->timeout(25)->get(
            "https://graph.microsoft.com/v1.0/sites/{$siteId}/drive/items/".rawurlencode($itemId)
        );
        if (!$response->successful()) return null;
        $item = $response->json();
        $url = $item['webUrl'] ?? '';
        $download = $item['@microsoft.graph.downloadUrl'] ?? '';
        $validUrl = fn ($value) => parse_url($value, PHP_URL_SCHEME) === 'https'
            && strtolower((string) parse_url($value, PHP_URL_HOST)) === strtolower($this->sharepointHost);
        if (!$validUrl($url) || !$validUrl($download) || empty($item['file'])
            || ($item['id'] ?? null) !== $itemId || (int) ($item['size'] ?? 0) < 5
            || (int) $item['size'] > 50 * 1024 * 1024) return null;
        // Signed download URL: no bearer credential sent to the download host.
        $file = Http::timeout(90)->get($download);
        if (!$file->successful()) return null;
        $bytes = $file->body();
        if (!str_starts_with($bytes, '%PDF-') || strlen($bytes) !== (int) $item['size']) return null;
        return ['item_id' => $itemId, 'url' => $url, 'size' => strlen($bytes),
            'modified_at' => $item['lastModifiedDateTime'] ?? '',
            'sha256' => hash('sha256', $bytes), 'content' => $bytes];
    }

    private function sanitizePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $path) ?? $path;
        $path = str_replace(['*', ':', '<', '>', '?', '|', '#', '%', '"', '{', '}', '~', '&'], '_', $path);
        $path = preg_replace('#/+#', '/', $path);

        $segments = array_map(function (string $segment) {
            $segment = preg_replace('/\s+/u', ' ', $segment) ?? $segment;
            $segment = trim($segment, " \t\n\r\0\x0B.");
            return $segment !== '' ? $segment : 'Sin especificar';
        }, explode('/', $path));

        return trim(implode('/', $segments), '/');
    }

    private function uploadToSiteId(string $token, string $siteId, string $fullPath, string $content, string $contentType, string $context): bool
    {
        $fileSize = strlen($content);
        $this->lastUploadResult['path'] = $fullPath;
        $folderPath = trim(dirname($fullPath), '.\\/');

        if ($folderPath !== '' && !$this->ensureFolderPath($token, $siteId, $folderPath, $context)) {
            return false;
        }

        if ($fileSize > 4 * 1024 * 1024) {
            return $this->uploadLargeFile($token, $siteId, $fullPath, $content, $contentType);
        }

        $url = $this->driveRootUrl($siteId, $fullPath, ':/content?@microsoft.graph.conflictBehavior=replace');
        $response = $this->putSmallFile($token, $url, $content, $contentType);
        $this->lastUploadResult['status'] = $response->status();

        if ($response->successful()) {
            Log::info($context . ': Archivo subido exitosamente', [
                'path'   => $fullPath,
                'size'   => $fileSize,
                'itemId' => $response->json('id'),
            ]);
            $this->lastUploadResult['ok'] = true;
            $this->lastUploadResult['item_id'] = $response->json('id');
            $this->lastUploadResult['error'] = null;
            return true;
        }

        if ($response->status() === 401) {
            Cache::forget('msgraph_access_token');
            $token = $this->getAccessToken();
            if ($token) {
                $response = $this->putSmallFile($token, $url, $content, $contentType);
                $this->lastUploadResult['status'] = $response->status();
                if ($response->successful()) {
                    Log::info($context . ': Archivo subido en reintento', ['path' => $fullPath]);
                    $this->lastUploadResult['ok'] = true;
                    $this->lastUploadResult['item_id'] = $response->json('id');
                    $this->lastUploadResult['error'] = null;
                    return true;
                }
            }
        }

        if ($response->status() === 409 && $this->isNameAlreadyExists($response)) {
            usleep(500000);
            $retry = $this->putSmallFile($token, $url, $content, $contentType);
            $this->lastUploadResult['status'] = $retry->status();
            if ($retry->successful()) {
                Log::info($context . ': Archivo subido tras conflicto temporal', ['path' => $fullPath]);
                $this->lastUploadResult['ok'] = true;
                $this->lastUploadResult['item_id'] = $retry->json('id');
                $this->lastUploadResult['error'] = null;
                return true;
            }

            if ($this->fileExists($token, $siteId, $fullPath)) {
                Log::warning($context . ': Archivo ya existía, se trata como subida idempotente', ['path' => $fullPath]);
                $this->lastUploadResult['ok'] = true;
                $this->lastUploadResult['error'] = null;
                return true;
            }

            $response = $retry;
        }

        $this->recordUploadError($context . ': Error subiendo archivo', [
            'path'   => $fullPath,
            'status' => $response->status(),
            'body'   => $response->body(),
        ]);

        return false;
    }

    private function putSmallFile(string $token, string $url, string $content, string $contentType)
    {
        return Http::withToken($token)
            ->withHeaders(['Content-Type' => $contentType])
            ->withBody($content, $contentType)
            ->put($url);
    }

    private function fileExists(string $token, string $siteId, string $fullPath): bool
    {
        return Http::withToken($token)
            ->get($this->driveRootUrl($siteId, $fullPath))
            ->successful();
    }

    private function ensureFolderPath(string $token, string $siteId, string $folderPath, string $context): bool
    {
        $currentPath = '';

        foreach (explode('/', $folderPath) as $segment) {
            $segment = trim($segment);
            if ($segment === '') {
                continue;
            }

            $parentPath = $currentPath;
            $currentPath = trim($currentPath . '/' . $segment, '/');

            if ($this->fileExists($token, $siteId, $currentPath)) {
                continue;
            }

            $url = $parentPath === ''
                ? "https://graph.microsoft.com/v1.0/sites/{$siteId}/drive/root/children"
                : $this->driveRootUrl($siteId, $parentPath, ':/children');

            $response = Http::withToken($token)->post($url, [
                'name' => $segment,
                'folder' => new \stdClass(),
                '@microsoft.graph.conflictBehavior' => 'replace',
            ]);

            if ($response->successful() || $response->status() === 409 || $this->fileExists($token, $siteId, $currentPath)) {
                continue;
            }

            $this->recordUploadError($context . ': Error creando carpeta SharePoint', [
                'path' => $currentPath,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return false;
        }

        return true;
    }

    private function isNameAlreadyExists($response): bool
    {
        return ($response->json('error.code') === 'nameAlreadyExists')
            || str_contains($response->body(), 'nameAlreadyExists');
    }

    private function driveRootUrl(string $siteId, string $fullPath, string $suffix = ''): string
    {
        $encodedPath = implode('/', array_map('rawurlencode', explode('/', $fullPath)));
        return "https://graph.microsoft.com/v1.0/sites/{$siteId}/drive/root:/{$encodedPath}{$suffix}";
    }

    private function recordUploadError(string $message, array $context = []): void
    {
        $this->lastError = ['message' => $message] + $context;
        $this->lastUploadResult['ok'] = false;
        $this->lastUploadResult['status'] = $context['status'] ?? ($this->lastUploadResult['status'] ?? null);
        $this->lastUploadResult['path'] = $context['path'] ?? ($this->lastUploadResult['path'] ?? null);
        $this->lastUploadResult['error'] = $message
            . (isset($context['status']) ? ': HTTP ' . $context['status'] : '')
            . (isset($context['body']) ? ' ' . substr($context['body'], 0, 500) : '');
        Log::error($message, $context);
    }
}
