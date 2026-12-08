<?php

namespace App\Controller;

use App\Repository\GalaxyRepository;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Request;

final class CarouselController extends AbstractController
{
    #[Route('/carousel', name: 'app_carousel')]
    public function index(Request $request, GalaxyRepository $galaxyRepository, CacheInterface $cache): Response
    {
        $page = max(1, $request->query->getInt('page', 1));
        $perPage = 6;
        $offset = ($page - 1) * $perPage;

        $carousel = $cache->get('carousel.data.v1', function (ItemInterface $item) use ($galaxyRepository): array {
            $item->expiresAfter(3600);

            $rows = $galaxyRepository->findCarouselData();
            $carousel = [];

            foreach ($rows as $row) {
                $id = $row['id'];

                if (!isset($carousel[$id])) {
                    $carousel[$id] = [
                        'title' => $row['title'],
                        'description' => $row['description'],
                        'files' => [],
                    ];
                }

                if ($row['file_id'] !== null) {
                    $carousel[$id]['files'][] = [
                        'filename_disk' => $row['filename_disk'],
                        'filename_stem' => $row['filename_stem'],
                        'width' => (int) ($row['width'] ?? 1200),
                        'height' => (int) ($row['height'] ?? 800),
                    ];
                }
            }

            return array_values($carousel);
        });
        $carousel = array_slice($carousel, $offset, $perPage);

        $html = $cache->get(sprintf('carousel.page.%d.v1', $page), function (ItemInterface $item) use ($carousel, $perPage, $page): string {
            $item->expiresAfter(3600);

            $response = $this->render('carousel/index.html.twig', [
                'carousel' => $carousel,
                'nextPage' => count($carousel) === $perPage ? $page + 1 : null,
            ]);

            return $response->getContent();
        });

        $response = new Response($html);
        $response->setPublic();
        $response->setMaxAge(300);
        $response->setSharedMaxAge(3600);
        $response->setEtag(hash('xxh128', $response->getContent()));

        return $response;
    }
}
