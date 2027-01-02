<?php

namespace App\Tests\Funcional;

use App\Entity\Usuario;

final class MenuTest extends CasoFuncional
{
    public function testUnaPaginaInteriorMarcaLaSeccionALaQuePertenece(): void
    {
        $this->ingresarComoAdministrador();

        foreach ([
            '/panel' => ['Inicio', 'page'],
            '/panel/simulacro' => ['Simulacro', 'page'],
            '/registrar_estudiantes/nuevo' => ['Estudiantes', 'true'],
            '/eleccion/escudo' => ['Elección', 'true'],
            '/participacion/lista' => ['Participación', 'true'],
        ] as $ruta => [$seccion, $valor]) {
            $pagina = $this->cliente->request('GET', $ruta);
            self::assertResponseIsSuccessful();
            $actual = $pagina->filter('#menu a[aria-current]');
            self::assertCount(1, $actual, $ruta);
            self::assertSame($seccion, $actual->text(), $ruta);
            self::assertSame($valor, $actual->attr('aria-current'), $ruta);
            self::assertSame($seccion, $pagina->filter('.admin-seccion')->text(), $ruta);
        }
    }

    public function testElBotonAbreElMenuYCadaRolVeSoloSusEnlaces(): void
    {
        $jurado = (new Usuario())->setEmail('jurado@example.com')->setNombre('Jurado')->setPassword('sin-uso')
            ->setRoles(['ROLE_JURADO'])->setEstado(true);
        $this->em()->persist($jurado);
        $this->em()->flush();
        $this->cliente->loginUser($jurado);

        $pagina = $this->cliente->request('GET', '/panel');
        $menu = $pagina->filter('#menu[popover]');

        self::assertSame('menu', $pagina->filter('button.admin-boton-menu')->attr('popovertarget'));
        self::assertSame(['Inicio', 'Mesa', 'Participación', 'Actas', 'Salir'], $menu->filter('a')->each(static fn ($a) => $a->text()));
    }
}
