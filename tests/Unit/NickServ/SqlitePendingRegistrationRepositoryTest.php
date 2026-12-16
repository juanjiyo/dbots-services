<?php

declare(strict_types=1);

namespace Dbots\Tests\Unit\NickServ;

use DateTimeImmutable;
use Dbots\Domain\Account\Nick;
use Dbots\NickServ\Adapter\Out\Persistence\SqlitePendingRegistrationRepository;
use Dbots\NickServ\Domain\PendingRegistration\PendingRegistration;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SqlitePendingRegistrationRepositoryTest extends TestCase
{
    #[Test]
    public function itDropsExpiredRegistrationsSoTheirPlainPasswordDoesNotLinger(): void
    {
        $repository = new SqlitePendingRegistrationRepository(new PDO('sqlite::memory:'));

        $repository->save(new PendingRegistration(new Nick('Old'), 'h', 'a@b.c', '111111', new DateTimeImmutable('-1 minute'), 'secret1'));
        $repository->save(new PendingRegistration(new Nick('Fresh'), 'h', 'a@b.c', '222222', new DateTimeImmutable('+15 minutes'), 'secret2'));

        self::assertNull($repository->findByNick(new Nick('Old')));
        self::assertNotNull($repository->findByNick(new Nick('Fresh')));
    }
}
