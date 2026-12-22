<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Storage\AccountStorage;
use App\Storage\StorageUsage;
use Twig\Attribute\AsTwigFunction;

/**
 * account_storage(user) : place occupée par le compte et son plafond.
 */
final readonly class StorageExtension
{
    public function __construct(private AccountStorage $storage)
    {
    }

    #[AsTwigFunction('account_storage')]
    public function accountStorage(User $user): StorageUsage
    {
        return $this->storage->usage($user);
    }
}
