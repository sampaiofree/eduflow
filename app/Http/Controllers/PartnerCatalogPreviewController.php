<?php

namespace App\Http\Controllers;

use App\Models\ContentPage;
use App\Services\PartnerCatalog;
use App\Services\VideoUrl;
use Illuminate\Http\Response;

class PartnerCatalogPreviewController extends Controller
{
    public function __invoke(PartnerCatalog $catalog, VideoUrl $videos, int $offer, int $content): Response
    {
        $item = $catalog->previewContent($offer, $content);
        $embed = $item->type === 'video' ? $videos->embed($item->video_url) : null;
        $materialReader = null;

        if ($item->type === 'pdf' && $item->material_format === 'images') {
            $pages = $item->pages()->where('school_id', $item->school_id)->get(['id', 'reading_path']);
            $materialReader = [
                'key' => "catalog:v1:{$offer}:{$content}:{$item->file_version}",
                'pages' => $pages->map(function (ContentPage $page) use ($offer, $item): array {
                    $parameters = ['offer' => $offer, 'content' => $item->id, 'page' => $page->id, 'v' => $item->file_version];
                    $original = route('partner.preview.page', $parameters);

                    return $page->reading_path === null ? ['url' => $original] : [
                        'url' => route('partner.preview.page', $parameters + ['tamanho' => 'leitura']),
                        'detailUrl' => $original,
                    ];
                }),
            ];
        }

        return response()->view('public.partner-catalog-preview', compact('item', 'embed', 'materialReader'))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('Content-Security-Policy', "frame-ancestors 'self'");
    }
}
