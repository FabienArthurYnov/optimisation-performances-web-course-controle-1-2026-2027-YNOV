<?php

namespace App\Repository;

use App\Entity\Galaxy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Galaxy>
 */
class GalaxyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Galaxy::class);
    }

    public function findCarouselData(): array
    {
        return $this->getEntityManager()->getConnection()->fetchAllAssociative(
            "SELECT g.id, g.title, g.description, g.sort,
                    mf.id AS association_id,
                    df.id AS file_id,
                    df.filename_disk,
                    CASE
                        WHEN position('.' in df.filename_disk) > 0
                        THEN split_part(df.filename_disk, '.', 1)
                        ELSE df.filename_disk
                    END AS filename_stem,
                    df.width,
                    df.height
             FROM galaxy g
             LEFT JOIN modeles m ON m.id = g.modele
             LEFT JOIN modeles_files mf ON mf.modeles_id = m.id
             LEFT JOIN directus_files df ON df.id = mf.directus_files_id
             ORDER BY g.sort ASC NULLS LAST, mf.id ASC"
        );
    }

    //    /**
    //     * @return Galaxy[] Returns an array of Galaxy objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('g')
    //            ->andWhere('g.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('g.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Galaxy
    //    {
    //        return $this->createQueryBuilder('g')
    //            ->andWhere('g.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
