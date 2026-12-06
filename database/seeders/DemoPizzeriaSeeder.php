<?php

namespace Database\Seeders;

use App\Models\DeliveryZone;
use App\Models\MenuItem;
use Illuminate\Database\Seeder;

/**
 * Fictional menu and delivery zones for the demo pizzeria.
 */
class DemoPizzeriaSeeder extends Seeder
{
    public function run(): void
    {
        $menu = [
            ['pizza', 'Margherita', 'Molho de tomate, muçarela de búfala e manjericão', 6900],
            ['pizza', 'Calabresa', 'Calabresa artesanal, cebola roxa e azeitona', 6400],
            ['pizza', 'Quatro Queijos', 'Muçarela, gorgonzola, parmesão e catupiry', 7400],
            ['pizza', 'Portuguesa', 'Presunto, ovo, cebola, ervilha e azeitona', 7200],
            ['pizza', 'Frango com Catupiry', 'Frango desfiado temperado e catupiry', 6900],
            ['pizza', 'Vegana de Abobrinha', 'Abobrinha grelhada, tomate-cereja e queijo vegetal', 7600],
            ['pizza', 'Chocolate com Morango', 'Chocolate ao leite e morangos frescos', 6200],
            ['bebida', 'Refrigerante lata', '350 ml', 700],
            ['bebida', 'Refrigerante 2 L', null, 1500],
            ['bebida', 'Suco natural de laranja', '500 ml', 1200],
            ['bebida', 'Água sem gás', '500 ml', 500],
            ['sobremesa', 'Petit gâteau', 'Com sorvete de creme', 2400],
            ['sobremesa', 'Pudim de leite', 'Fatia', 1600],
        ];

        foreach ($menu as [$category, $name, $description, $price]) {
            MenuItem::updateOrCreate(
                ['category' => $category, 'name' => $name],
                ['description' => $description, 'price_cents' => $price, 'available' => true],
            );
        }

        $zones = [
            ['Vila Demo', 500, 30],
            ['Pinheiros', 800, 40],
            ['Vila Madalena', 800, 40],
            ['Perdizes', 900, 45],
            ['Butantã', 1000, 50],
            ['Lapa', 1200, 55],
        ];

        foreach ($zones as [$neighborhood, $fee, $eta]) {
            DeliveryZone::updateOrCreate(
                ['normalized_name' => DeliveryZone::normalize($neighborhood)],
                ['neighborhood' => $neighborhood, 'fee_cents' => $fee, 'eta_minutes' => $eta],
            );
        }
    }
}
