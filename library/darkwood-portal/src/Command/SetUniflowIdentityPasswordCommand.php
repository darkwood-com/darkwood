<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

use function is_string;
use function sprintf;

#[AsCommand(
    name: 'darkwood:identity:set-uniflow-password',
    description: 'Set the Darkwood Identity password for an Uniflow publishing account.',
)]
final class SetUniflowIdentityPasswordCommand extends Command
{
    private const array ACCOUNTS = [
        'public@uniflow.io' => 'public',
        'darkwaar@uniflow.io' => 'darkwaar',
    ];

    public function __construct(
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'public@uniflow.io or darkwaar@uniflow.io');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = strtolower(trim($input->getArgument('email')));
        $username = self::ACCOUNTS[$email] ?? null;
        if ($username === null) {
            $io->error('Specify public@uniflow.io or darkwaar@uniflow.io.');

            return Command::INVALID;
        }

        if (!$input->isInteractive() || !stream_isatty(STDIN)) {
            $io->error('Run this command in an interactive terminal.');

            return Command::INVALID;
        }

        $user = $this->users->findOneByEmail($email);
        if ($user?->getUsername() !== $username) {
            $user = null;
        }
        if (!$user instanceof User || !$user->canAuthenticate()) {
            $io->error('The matching Darkwood Identity account is missing or cannot authenticate.');

            return Command::FAILURE;
        }
        $oldHash = $user->getPassword();

        /** @var QuestionHelper $helper */
        $helper = $this->getHelper('question');
        $question = static fn (string $prompt): Question => (new Question($prompt))
            ->setHidden(true)
            ->setHiddenFallback(false)
            ->setTrimmable(false)
            ->setNormalizer(static fn (?string $value): ?string => $value === null ? null : rtrim($value, "\r\n"))
        ;

        try {
            $password = $helper->ask($input, $output, $question(sprintf('New password for %s: ', $email)));
            $confirmation = $helper->ask($input, $output, $question('Confirm new password: '));
        } catch (RuntimeException) {
            $io->error('Password entry was interrupted or could not be hidden.');

            return Command::FAILURE;
        }

        if (!is_string($password) || trim($password) === '') {
            $io->error('Enter a non-empty password.');

            return Command::INVALID;
        }

        if ($password !== $confirmation) {
            $io->error('The passwords do not match.');

            return Command::INVALID;
        }

        $hash = $this->passwordHasher->hashPassword($user, $password);
        unset($password, $confirmation);

        $changed = $this->em->wrapInTransaction(function () use ($user, $email, $username, $oldHash, $hash): bool {
            // Lock only the identity row. Doctrine may join optional relations when refreshing the entity.
            $connection = $this->em->getConnection();
            if (false === $connection->fetchOne(
                'SELECT id FROM ' . $connection->quoteIdentifier('darkwood_portal_user') . ' WHERE id = ? FOR UPDATE',
                [$user->getId()],
            )) {
                return false;
            }

            $this->em->refresh($user);
            if ($user->getEmail() !== $email || $user->getUsername() !== $username
                || !$user->canAuthenticate() || $user->getPassword() !== $oldHash) {
                return false;
            }

            $user->setPassword($hash);
            $user->setUniflowActivationRequired(false);
            $user->setResetToken(null);
            $user->setResetRequestedAt(null);

            return true;
        });

        if (!$changed) {
            $io->error('The account changed during password entry. Verify the account before trying again.');

            return Command::FAILURE;
        }

        $io->success(sprintf('The Darkwood Identity password was saved for %s.', $email));

        return Command::SUCCESS;
    }
}
