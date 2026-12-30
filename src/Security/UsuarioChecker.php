<?php

namespace App\Security;

use App\Entity\Usuario;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Impide el ingreso de las cuentas inactivas.
 */
class UsuarioChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
    }

    // Después de comprobar la contraseña, para no revelar a cualquiera qué cuentas existen.
    public function checkPostAuth(UserInterface $user): void
    {
        if ($user instanceof Usuario && !$user->isEstado()) {
            throw new CustomUserMessageAccountStatusException('Tu cuenta está inactiva.');
        }
    }
}
