<?php

beforeEach(fn () => $this->info = require dirname(__DIR__, 3).'/app/Modules/Facilities/Database/Seeders/data/campus-map-c1-info.php');

it('trae los 25 edificios con lo que hoy está en BINFO', function () {
    expect($this->info['buildings'])->toHaveCount(25)
        ->and($this->info['buildings']['Edificio Rivera Lara']['departments'])->toBe(['110600', '110300', '112300', '110700', '111300', '111200', '110500'])
        ->and($this->info['buildings']['Edificio Eléctrica']['departments'])->toBe(['110500'])
        ->and($this->info['buildings']['Edificio V - Centro de idiomas']['departments'])->toBe([])
        ->and($this->info['buildings']['Gimnasio']['height'])->toBe(15)
        ->and($this->info['buildings']['Centro de Información'])->toMatchArray(['code' => 'CI', 'name' => 'Centro de Información (Biblioteca)', 'category' => 'Servicios', 'phone' => '(656) 688-2500 Ext. 2181', 'synonyms' => 'biblioteca ci', 'photo' => 'Biblioteca.webp'])
        ->and($this->info['buildings']['Edificio Q - Editorial']['photo'])->toBeNull();
});

it('trae los espacios con ficha, la foto de la oficina del departamento y el giro de Guillot', function () {
    expect(array_keys($this->info['spaces']))->toBe(['Consultorio Médico', 'Liebre Shop', 'Sala de alumnos'])
        ->and($this->info['office_photos'])->toBe(['Edificio Rivera Lara|Departamento Economico Administrativo' => 'eco-admin.webp'])
        ->and($this->info['rotations'])->toBe(['Edificio Guillot' => 180]);
});
