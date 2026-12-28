<?php

namespace App\Controller;

use App\Repository\AlbumRepository;
use App\Repository\PersonRepository;
use App\Repository\PhotoRepository;
use App\Repository\TagRepository;
use App\Service\PublicSiteUrlBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class SitemapController
{
    private const STATIC_PAGES = ['', 'timeline', 'memories', 'popular', 'map', 'tags'];
    private const PHOTO_PAGE_SIZE = 45000;
    private const MIN_TAG_PHOTOS = 5;

    public function __construct(
        private readonly AlbumRepository $albums,
        private readonly PersonRepository $people,
        private readonly TagRepository $tags,
        private readonly PhotoRepository $photos,
        private readonly PublicSiteUrlBuilder $siteUrls,
    ) {
    }

    #[Route('/sitemap.xml', name: 'sitemap_xml', methods: ['GET'], priority: 50)]
    public function index(Request $request): Response
    {
        $sitemaps = ['sitemap-pages.xml'];
        $photoPages = max(1, (int) ceil($this->photos->countPublicWithFilename() / self::PHOTO_PAGE_SIZE));
        for ($page = 1; $page <= $photoPages; ++$page) {
            $sitemaps[] = 1 === $page ? 'sitemap-photos.xml' : 'sitemap-photos-'.$page.'.xml';
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($sitemaps as $path) {
            $xml .= '  <sitemap><loc>'.htmlspecialchars($this->siteUrls->page($path, $request), \ENT_XML1).'</loc></sitemap>'."\n";
        }
        $xml .= "</sitemapindex>\n";

        return $this->xml($xml);
    }

    #[Route('/sitemap-pages.xml', name: 'sitemap_pages_xml', methods: ['GET'], priority: 50)]
    public function pages(Request $request): Response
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
            if ($row['photoCount'] < self::MIN_TAG_PHOTOS) {
                continue;
            }
            $entries[] = ['tags/'.$row['tag']->getSlug(), null];
        }

        return $this->xml($this->urlset($entries, $request));
    }

    #[Route('/sitemap-photos.xml', name: 'sitemap_photos_xml', methods: ['GET'], priority: 50)]
    public function photos(Request $request): Response
    {
        return $this->photoPage($request, 1);
    }

    #[Route(
        '/sitemap-photos-{page}.xml',
        name: 'sitemap_photos_page_xml',
        methods: ['GET'],
        requirements: ['page' => '[2-9][0-9]*'],
        priority: 50,
    )]
    public function photoPage(Request $request, int $page): Response
    {
        $total = $this->photos->countPublicWithFilename();
        $photoPages = max(1, (int) ceil($total / self::PHOTO_PAGE_SIZE));
        if ($page < 1 || $page > $photoPages) {
            throw new NotFoundHttpException('Sitemap not found.');
        }

        $entries = [];
        $offset = ($page - 1) * self::PHOTO_PAGE_SIZE;
        foreach ($this->photos->iteratePublicWithFilename($offset, self::PHOTO_PAGE_SIZE) as $row) {
            $createdAt = $row['createdAt'];
            $entries[] = [
                $row['slug'].'/'.rawurlencode((string) $row['filename']),
                $createdAt instanceof \DateTimeInterface ? $createdAt : null,
            ];
        }

        return $this->xml($this->urlset($entries, $request));
    }

    /**
     * @param list<array{0: string, 1: ?\DateTimeInterface}> $entries
     */
    private function urlset(array $entries, Request $request): string
    {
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

        return $xml;
    }

    private function xml(string $xml): Response
    {
        return new Response($xml, Response::HTTP_OK, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
