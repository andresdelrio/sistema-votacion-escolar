<?php

namespace App\Tests\Funcional;

use App\Entity\Usuario;
use App\Service\ActaService;

final class ActaTest extends CasoFuncional
{
    public function testActaDeAperturaConLaUrnaEnCero(): void
    {
        $this->fijarHorario('+1 hour', '+2 hours');
        $this->crearCandidato('Candidata Uno');
        $this->crearEstudiante('1001');
        $this->ingresarComoAdministrador();

        $this->descargar('apertura');
        $texto = $this->textoDe('apertura');
        self::assertStringContainsString('La urna electrónica está en cero', $texto);
        self::assertStringContainsString('Candidata Uno', $texto);
        self::assertStringContainsString('Estudiantes habilitados para votar 1', $texto);
    }

    public function testConVotosElActaDeAperturaNoCertificaLaUrnaEnCero(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $this->votarPor($candidato);

        $texto = $this->textoDe('apertura');
        self::assertStringContainsString('No certifica que la urna estuviera en cero', $texto);
        self::assertStringNotContainsString('La urna electrónica está en cero', $texto);
    }

    public function testElActaDeCierreEsperaAlCierreYLlevaLosResultados(): void
    {
        $candidato = $this->crearCandidato('Candidata Uno');
        $this->crearCandidato('Candidata Dos');
        $this->crearEstudiante('1001');
        $this->crearEstudiante('1002');
        $this->identificarse('1001');
        $this->votarPor($candidato);
        $this->ingresarComoAdministrador();

        $this->cliente->request('GET', '/actas/cierre');
        self::assertResponseRedirects('/actas');
        $this->cliente->followRedirect();
        self::assertSelectorNotExists('a[href="/actas/cierre"]');

        $this->fijarHorario('-2 hours', '-1 hour');
        $this->descargar('cierre');
        $texto = $this->textoDe('cierre');
        self::assertStringContainsString('Estudiantes que votaron 1 50,0 %', $texto);
        self::assertStringContainsString('Estudiantes que no votaron 1 50,0 %', $texto);
        self::assertStringContainsString('coinciden con los estudiantes que votaron (1)', $texto);
        self::assertStringContainsString('Candidata Uno 1 100,0 %', $texto);
        self::assertStringContainsString('Candidata Dos 0 0,0 %', $texto);
    }

    public function testQuienPuedeDescargarCadaActa(): void
    {
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->cliente->request('GET', '/actas/apertura');
        self::assertResponseRedirects('/login');

        foreach (['ROLE_JURADO' => 403, 'ROLE_OBSERVADOR' => 200] as $rol => $cierre) {
            $usuario = (new Usuario())->setEmail($rol.'@example.com')->setNombre($rol)->setPassword('sin-uso')->setRoles([$rol])->setEstado(true);
            $em = $this->em();
            $em->persist($usuario);
            $em->flush();
            $this->cliente->loginUser($usuario);

            foreach (['/actas' => 200, '/actas/apertura' => 200, '/actas/cierre' => $cierre] as $ruta => $codigo) {
                $this->cliente->request('GET', $ruta);
                self::assertResponseStatusCodeSame($codigo, $rol.' '.$ruta);
            }
        }
    }

    private function descargar(string $tipo): void
    {
        $this->cliente->request('GET', '/actas');
        $this->cliente->clickLink('Descargar acta de '.$tipo);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringStartsWith('%PDF-', $this->cliente->getResponse()->getContent());
    }

    /** El PDF va comprimido, así que se revisa la página de la que sale. */
    private function textoDe(string $tipo): string
    {
        $html = static::getContainer()->get(ActaService::class)->html($tipo);

        return trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace('<', ' <', $html))));
    }
}
