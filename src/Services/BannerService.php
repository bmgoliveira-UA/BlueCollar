<?php
declare(strict_types=1);

namespace App\Services;

use App\Repository\BannerGateway;
use App\Support\Image;

final class BannerService
{
    // Faixa larga, três vezes mais comprida do que alta
    private const WIDTH  = 1200;
    private const HEIGHT = 400;

    public function __construct(private BannerGateway $banners) {}

    public function path(int $userId): ?string
    {
        return $this->banners->isProfessional($userId) ? BannerGateway::locate($userId) : null;
    }

    /** @param array{tmp:string,mime:string,ext:string,size:int} $upload */
    public function save(int $userId, array $upload): void
    {
        if (!$this->banners->isProfessional($userId)) {
            throw new ForbiddenException('Só um profissional pode ter banner.');
        }

        $image = Image::prepare($upload, self::WIDTH, self::HEIGHT, self::WIDTH / self::HEIGHT);
        $this->banners->store($userId, $image['bytes'], $image['ext']);
    }

    public function remove(int $userId): void
    {
        $this->banners->delete($userId);
    }
}