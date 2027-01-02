<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\Request;

/** Tramo de una lista larga. Un número fuera de rango se ajusta a la página válida más cercana. */
final class Pagina
{
    /** Cuántos se pueden mostrar por página, además de todos. El primero es el habitual. */
    public const TAMANOS = [50, 100, 200, 500];

    public readonly int $numero;
    public readonly int $paginas;

    public function __construct(int $pedida, public readonly int $total, public readonly int $porPagina = self::TAMANOS[0])
    {
        $this->paginas = max(1, (int) ceil($total / $porPagina));
        $this->numero = min(max(1, $pedida), $this->paginas);
    }

    /** Lee de la dirección «pagina» y «mostrar», que es uno de los tamaños o «todos». */
    public static function pedida(Request $request, int $total): self
    {
        $mostrar = (string) $request->query->get('mostrar');
        $porPagina = match (true) {
            'todos' === $mostrar => max($total, self::TAMANOS[0]),
            \in_array((int) $mostrar, self::TAMANOS, true) => (int) $mostrar,
            default => self::TAMANOS[0],
        };

        return new self((int) $request->query->get('pagina', '1'), $total, $porPagina);
    }

    /** @return array<string, int|string> Lo que llevan los enlaces para conservar el tamaño elegido. */
    public function parametros(): array
    {
        return match (true) {
            self::TAMANOS[0] === $this->porPagina => [],
            \in_array($this->porPagina, self::TAMANOS, true) => ['mostrar' => $this->porPagina],
            default => ['mostrar' => 'todos'],
        };
    }

    /**
     * Tamaños que sirven para esta lista. Cada uno lleva a la página donde queda el primer elemento que se ve ahora.
     *
     * @return list<array{texto: string, elegido: bool, parametros: array<string, int|string>}>
     */
    public function opciones(): array
    {
        $opciones = [];
        foreach (self::TAMANOS as $tamano) {
            if ($tamano < $this->total) {
                $opciones[] = [
                    'texto' => (string) $tamano,
                    'elegido' => $tamano === $this->porPagina,
                    'parametros' => ['mostrar' => $tamano, 'pagina' => intdiv($this->salto(), $tamano) + 1],
                ];
            }
        }
        if ($opciones) {
            $opciones[] = ['texto' => 'Todos', 'elegido' => 1 === $this->paginas, 'parametros' => ['mostrar' => 'todos']];
        }

        return $opciones;
    }

    /** Cuántos elementos hay antes de esta página. */
    public function salto(): int
    {
        return ($this->numero - 1) * $this->porPagina;
    }

    public function hasta(): int
    {
        return min($this->total, $this->salto() + $this->porPagina);
    }

    /** @return list<int> La primera, la última y las vecinas de la actual. */
    public function enlaces(): array
    {
        return array_values(array_filter(
            array_unique([1, $this->numero - 1, $this->numero, $this->numero + 1, $this->paginas]),
            fn (int $n) => $n >= 1 && $n <= $this->paginas,
        ));
    }
}
