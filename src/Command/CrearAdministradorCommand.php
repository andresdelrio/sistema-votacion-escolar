<?php

namespace App\Command;

use App\Entity\Usuario;
use App\Repository\UsuarioRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:crear-administrador',
    description: 'Crea una cuenta de administrador, o la reactiva con una contraseña nueva si ya existe',
)]
class CrearAdministradorCommand extends Command
{
    private const CONTRASENA_MINIMA = 12;

    public function __construct(
        private readonly UsuarioRepository $usuarios,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Correo con el que ingresará')
            ->addArgument('nombre', InputArgument::REQUIRED, 'Nombre de la persona');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = $input->getArgument('email');

        if (!filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $io->error('El correo no es válido.');

            return Command::FAILURE;
        }

        // Se pide por teclado para que no quede en el historial de la terminal.
        $contrasena = (string) $io->askHidden(sprintf('Contraseña (mínimo %d caracteres)', self::CONTRASENA_MINIMA));
        if (mb_strlen($contrasena) < self::CONTRASENA_MINIMA) {
            $io->error(sprintf('La contraseña debe tener al menos %d caracteres.', self::CONTRASENA_MINIMA));

            return Command::FAILURE;
        }

        $usuario = $this->usuarios->findOneBy(['email' => $email]) ?? (new Usuario())->setEmail($email);
        $usuario->setNombre($input->getArgument('nombre'));
        $usuario->setRoles(['ROLE_ADMIN']);
        $usuario->setEstado(true);
        $usuario->setPassword($this->hasher->hashPassword($usuario, $contrasena));

        $this->em->persist($usuario);
        $this->em->flush();

        $io->success(sprintf('%s ya puede ingresar como administrador.', $email));

        return Command::SUCCESS;
    }
}
