<?php

declare(strict_types=1);

namespace App\Tests;

use App\Command\SetUniflowIdentityPasswordCommand;
use App\Entity\User;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\HelperSet;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SetUniflowIdentityPasswordCommandTest extends TestCase
{
    public function testRejectsAnUnrelatedIdentity(): void
    {
        $tester = $this->commandWithoutDatabase();

        self::assertSame(Command::INVALID, $tester->execute(['email' => 'someone@example.org']));
        self::assertStringContainsString('Specify public@uniflow.io or darkwaar@uniflow.io.', $tester->getDisplay());
    }

    public function testRefusesNonInteractiveInput(): void
    {
        $tester = $this->commandWithoutDatabase();

        self::assertSame(Command::INVALID, $tester->execute(['email' => 'darkwaar@uniflow.io'], ['interactive' => false]));
        self::assertStringContainsString('interactive terminal', $tester->getDisplay());
    }

    public function testSavesHashAndClearsActivationWithoutVerifyingMailbox(): void
    {
        if (!stream_isatty(STDIN)) {
            self::markTestSkipped('Run this command test in a terminal to exercise interactive entry.');
        }

        $user = (new User())->setUsername('public');
        $user->setEmail('public@uniflow.io');
        $user->setUniflowActivationRequired(true);
        $user->setResetToken('pending-token');
        $user->setResetRequestedAt(new DateTimeImmutable());
        // Imported identities can sign in without a verified mailbox.
        new ReflectionProperty(User::class, 'emailVerificationRequired')->setValue($user, false);
        $users = $this->createMock(UserRepository::class);
        $users->expects(self::once())->method('findOneByEmail')->with('public@uniflow.io')->willReturn($user);
        new ReflectionProperty(User::class, 'id')->setValue($user, 23);
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('quoteSingleIdentifier')->with('darkwood_portal_user')->willReturn('"darkwood_portal_user"');
        $connection->expects(self::once())->method('fetchOne')->with('SELECT id FROM "darkwood_portal_user" WHERE id = ? FOR UPDATE', [23])->willReturn(23);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::once())->method('getConnection')->willReturn($connection);
        $manager->expects(self::once())->method('wrapInTransaction')->willReturnCallback(static fn (callable $work): bool => $work());
        $manager->expects(self::once())->method('refresh')->with($user, LockMode::NONE);
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->expects(self::once())->method('hashPassword')->with($user, ' example password ')->willReturn('stored hash');
        $helper = $this->createMock(QuestionHelper::class);
        $helper->expects(self::exactly(2))->method('ask')->willReturnCallback(static function ($input, $output, Question $question): string {
            self::assertTrue($question->isHidden());
            self::assertFalse($question->isHiddenFallback());

            return ($question->getNormalizer())(" example password \n");
        });
        $command = new SetUniflowIdentityPasswordCommand($users, $hasher, $manager);
        $command->setHelperSet(new HelperSet(['question' => $helper]));
        $tester = new CommandTester($command);

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'public@uniflow.io']));
        self::assertSame('stored hash', $user->getPassword());
        self::assertFalse($user->isVerified());
        self::assertFalse($user->isUniflowActivationRequired());
        self::assertNull($user->getResetToken());
        self::assertNull($user->getResetRequestedAt());
        self::assertStringNotContainsString('example password', $tester->getDisplay());
    }

    private function commandWithoutDatabase(): CommandTester
    {
        $users = $this->createMock(UserRepository::class);
        $users->expects(self::never())->method('findOneByEmail');

        return new CommandTester(new SetUniflowIdentityPasswordCommand(
            $users,
            self::createStub(UserPasswordHasherInterface::class),
            self::createStub(EntityManagerInterface::class),
        ));
    }
}
