<?php

namespace App\Controller;

use App\Repository\AlbumRepository;
use App\Repository\PersonRepository;
use App\Repository\TagRepository;
use App\Service\PublicSiteUrlBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class SitemapController
{
    private const STATIC_PAGES = ['', 'timeline', 'memories', 'popular', 'map', 'tags'];

    public function __construct(
        private readonly AlbumRepository $albums,
        private readonly PersonRepository $people,
        private readonly TagRepository $tags,
        private readonly PublicSiteUrlBuilder $siteUrls,
    ) {
    }

    // ponytail: single file, sitemap protocol caps at 50k URLs; switch to a sitemap index past that.
    #[Route('/sitemap.xml', name: 'sitemap_xml', methods: ['GET'], priority: 50)]
    public function __invoke(Request $request): Response
    {
        $entries = [];
        foreach (self::STATIC_PAGES as $page) {
            $entries[] = [$page, null];
        }

        $locations = [];
        foreach ($this->albums->findAllPublic() as $album) {
            $entries[] = [$album->getSlug(), $album->getUpdatedAt()];
            if (null !== $location = $album->getLocation()) {
                $locations[$location->getId()->toRfc4122()] = true;
            }
        }
        foreach (array_keys($locations) as $id) {
            $entries[] = ['locations/'.$id, null];
        }

        foreach ($this->people->searchNamedPublic(null, 50000) as $person) {
            $entries[] = ['people/'.$person->getId()->toRfc4122(), null];
        }

        foreach ($this->tags->listPublicWithPhotoCount() as $row) {
            $entries[] = ['tags/'.$row['tag']->getSlug(), null];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($entries as [$path, $lastmod]) {
            $xml .= '  <url><loc>'.htmlspecialchars($this->siteUrls->page($path, $request), \ENT_XML1).'</loc>';
            if (null !== $lastmod) {
                $xml .= '<lastmod>'.$lastmod->format('Y-m-d').'</lastmod>';
            }
            $xml .= "</url>\n";
        }
        $xml .= "</urlset>\n";

        return new Response($xml, Response::HTTP_OK, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
