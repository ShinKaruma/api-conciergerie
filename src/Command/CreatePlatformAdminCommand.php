<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\PlatformAdmin;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'concierway:admin:create', description: 'Créer un compte d’exploitation Concierway.')]
final class CreatePlatformAdminCommand extends Command
{
    public function __construct(private EntityManagerInterface $em, private UserPasswordHasherInterface $hasher)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = strtolower(trim($input->getArgument('email')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 180
            || $this->em->getRepository(PlatformAdmin::class)->findOneBy(['email' => $email])) {
            $output->writeln('<error>Adresse invalide ou déjà utilisée.</error>');
            return Command::FAILURE;
        }
        if (!$input->isInteractive()) {
            $output->writeln('<error>Exécutez la commande dans un terminal interactif.</error>');
            return Command::FAILURE;
        }
        $prompt = (new Question('Mot de passe : '))->setHidden(true)->setHiddenFallback(false);
        $confirm = (new Question('Confirmez le mot de passe : '))->setHidden(true)->setHiddenFallback(false);
        $password = $this->getHelper('question')->ask($input, $output, $prompt);
        if (!is_string($password) || strlen($password) < 14 || strlen($password) > 72
            || $password !== $this->getHelper('question')->ask($input, $output, $confirm)) {
            $output->writeln('<error>Utilisez de 14 à 72 octets et confirmez le même mot de passe.</error>');
            return Command::FAILURE;
        }
        $admin = new PlatformAdmin($email);
        $admin->setPassword($this->hasher->hashPassword($admin, $password));
        $this->em->persist($admin);
        $this->em->flush();
        $output->writeln('<info>Compte administrateur créé.</info>');
        return Command::SUCCESS;
    }
}
