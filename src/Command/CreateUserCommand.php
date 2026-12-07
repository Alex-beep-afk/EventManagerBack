<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'app:user:create', description: "Crée un compte d'accès à l'API")]
final readonly class CreateUserCommand
{
    private const int MIN_PASSWORD_LENGTH = 12;
    private const int MAX_ATTEMPTS = 3;

    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $passwordHasher,
        private ValidatorInterface $validator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Email du compte (identifiant de connexion)')] string $email,
    ): int {
        // Mot de passe demandé en saisie masquée : jamais en argument (historique du shell).
        // Tentatives limitées : sans limite, une entrée fermée (stdin redirigé) boucle indéfiniment.
        $question = (new Question('Mot de passe'))
            ->setHidden(true)
            ->setHiddenFallback(false)
            ->setMaxAttempts(self::MAX_ATTEMPTS)
            ->setValidator(function (?string $value): string {
                if (null === $value || mb_strlen($value) < self::MIN_PASSWORD_LENGTH) {
                    throw new \RuntimeException(\sprintf('Le mot de passe doit contenir au moins %d caractères.', self::MIN_PASSWORD_LENGTH));
                }

                return $value;
            });
        $password = $io->askQuestion($question);

        $confirmation = $io->askHidden('Confirmation du mot de passe');
        if ($password !== $confirmation) {
            $io->error('Les mots de passe ne correspondent pas.');

            return Command::FAILURE;
        }

        $user = (new User())->setEmail($email);
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));

        $violations = $this->validator->validate($user);
        if (\count($violations) > 0) {
            foreach ($violations as $violation) {
                $io->error(\sprintf('%s : %s', $violation->getPropertyPath(), $violation->getMessage()));
            }

            return Command::FAILURE;
        }

        $this->em->persist($user);
        $this->em->flush();

        $io->success(\sprintf('Compte "%s" créé.', $user->getEmail()));

        return Command::SUCCESS;
    }
}
