<?php

declare(strict_types=1);

namespace App\Tests\Unit\Storage;

use App\Storage\DiskUsage;
use App\Storage\StorageUsage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class StorageUsageTest extends TestCase
{
    public function testLimit(): void
    {
        $usage = new StorageUsage(799, 1000);
        self::assertSame(79, $usage->percent());
        self::assertFalse($usage->isNearlyFull());
        self::assertTrue($usage->accepts(201));
        self::assertFalse($usage->accepts(202));

        self::assertTrue((new StorageUsage(800, 1000))->isNearlyFull());
        // 99,9 % n'est pas affiché « 100 % »
        self::assertSame(99, (new StorageUsage(999, 1000))->percent());
        self::assertFalse((new StorageUsage(999, 1000))->isFull());

        $full = new StorageUsage(1500, 1000);
        self::assertTrue($full->isFull());
        self::assertSame(100, $full->percent());
        self::assertFalse($full->accepts(0));
    }

    public function testWithoutLimitEverythingFits(): void
    {
        $usage = new StorageUsage(\PHP_INT_MAX, null);
        self::assertTrue($usage->accepts(1000));
        self::assertFalse($usage->isFull());
        self::assertFalse($usage->isNearlyFull());
    }

    public function testDiskUsageAddsFilesAndFolders(): void
    {
        $directory = sys_get_temp_dir().'/tickly-usage-'.bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($directory.'/a.pdf', str_repeat('a', 100));
        $filesystem->dumpFile($directory.'/pages/3/b.png', str_repeat('b', 50));

        try {
            self::assertSame(150, DiskUsage::of($directory));
            self::assertSame(100, DiskUsage::of($directory.'/a.pdf', $directory.'/absent.pdf'));
        } finally {
            $filesystem->remove($directory);
        }
    }
}
