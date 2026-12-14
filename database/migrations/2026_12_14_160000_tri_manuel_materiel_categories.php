<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * L'ordre des catégories devient modifiable : elles sont numérotées de 1 à n dans l'ordre de
 * l'arbre affiché jusqu'ici (alphabétique, chacune suivie de ses sous-catégories). L'unicité disparaît, car un déplacement décale les
 * catégories suivantes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materiel_categories', function (Blueprint $table) {
            $table->dropUnique(['tri']);
        });

        $byParent = DB::table('materiel_categories')
            ->get(['id', 'parent_id', 'designation'])
            ->sort(fn (object $a, object $b) => strnatcasecmp(Str::ascii($a->designation), Str::ascii($b->designation)))
            ->groupBy('parent_id');
        $tri = 0;
        $walk = function (?int $parentId) use (&$walk, &$tri, $byParent): void {
            foreach ($byParent->get($parentId ?? '', []) as $categorie) {
                DB::table('materiel_categories')->where('id', $categorie->id)->update(['tri' => ++$tri]);
                $walk($categorie->id);
            }
        };
        $walk(null);
    }

    public function down(): void
    {
        Schema::table('materiel_categories', function (Blueprint $table) {
            $table->unique('tri');
        });
    }
};
