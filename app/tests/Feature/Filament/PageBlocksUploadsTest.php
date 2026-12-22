<?php

use App\Filament\Blocks\PageBlocks;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Component;

/**
 * Las vistas de los bloques leen las subidas del disco `public`. Si un campo usa el disco por
 * defecto de Filament (`local`, privado), la imagen se sube bien pero no se ve en el sitio.
 *
 * @return list<FileUpload>
 */
function collectFileUploads(array $components): array
{
    $found = [];

    foreach ($components as $component) {
        if ($component instanceof FileUpload) {
            $found[] = $component;

            continue;
        }

        if ($component instanceof Component) {
            $found = array_merge($found, collectFileUploads($component->getDefaultChildComponents()));
        }
    }

    return $found;
}

it('guarda las subidas de los bloques en el disco público', function () {
    $uploads = collectFileUploads(PageBlocks::for());

    expect($uploads)->not->toBeEmpty();

    foreach ($uploads as $upload) {
        expect($upload->getDiskName())->toBe('public')
            ->and($upload->getVisibility())->toBe('public');
    }
});

it('no acepta SVG en las imágenes de los bloques', function () {
    foreach (collectFileUploads(PageBlocks::for()) as $upload) {
        expect($upload->getAcceptedFileTypes())->not->toContain('image/svg+xml')
            ->and($upload->getAcceptedFileTypes())->not->toContain('image/*');
    }
});
