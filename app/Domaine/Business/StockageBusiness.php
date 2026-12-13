<?php

namespace App\Domaine\Business;

use Illuminate\Support\Facades\Storage;

class StockageBusiness
{
    private const DOCUMENT_CATEGORIES = ['controles_medicaux', 'excuses', 'logo'];

    /**
     * Nombre de fichiers et taille en octets par catégorie pour un SIS.
     *
     * @return array<string, array{files: int, bytes: int}>
     */
    public static function usage(string $sisKey): array
    {
        $files = collect(["photos/$sisKey", "documents/$sisKey"])
            ->flatMap(fn($directory) => Storage::listContents($directory, true)->toArray())
            ->filter(fn($item) => $item->isFile())
            ->groupBy(fn($file) => self::category($file->path()));

        return collect(['photos', ...self::DOCUMENT_CATEGORIES, 'autres'])
            ->mapWithKeys(fn($category) => [$category => [
                'files' => $files->get($category)?->count() ?? 0,
                'bytes' => $files->get($category)?->sum(fn($file) => $file->fileSize()) ?? 0,
            ]])
            ->all();
    }

    private static function category(string $path): string
    {
        [$root, , $folder] = explode('/', $path);

        return match (true) {
            $root === 'photos' => 'photos',
            in_array($folder, self::DOCUMENT_CATEGORIES, true) => $folder,
            default => 'autres',
        };
    }
}
