<?php

namespace Database\Seeders;

use App\Models\Aroma;
use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Catálogo de fragancias tomado del registro de ventas (CLAVE- NOMBRE DEL AROMA).
 * Se unificaron errores de captura (ej. SAUAGE → SAUVAGE, F11123 → F1123).
 */
class AromaSeeder extends Seeder
{
    public function run(): void
    {
        $aromas = [
            // Caballero
            'M1' => 'AZZARO', 'M5' => 'PACO RABANNE', 'M10' => 'VETIVER', 'M14' => 'DRAKKAR',
            'M185' => 'FARENHEIT', 'M187' => 'ETERNITY', 'M190' => 'COOL WATER', 'M193' => 'BOSS',
            'M220' => 'ANIMALE', 'M225' => 'EGOISTE PLATINUM', 'M226' => 'POLO SPORT', 'M233' => 'DOLCE AND GABBANA',
            'M631' => 'ADG', 'M712' => 'NAUTICA', 'M725' => '360', 'M726' => 'TOMMY',
            'M729' => 'JEAN PAUL', 'M773' => 'EMPORIO', 'M779' => '212', 'M812' => 'SWISS ARMY',
            'M841' => 'FERRARI', 'M856' => 'POLO BLUE', 'M883' => '360 RED', 'M886' => 'LACOSTE RED',
            'M890' => 'ALLURE HOMME SPORT', 'M898' => 'HUGO OSCURO', 'M899' => 'CK ONE', 'M911' => 'POLO BLACK',
            'M930' => '212 SEXY', 'M943' => 'NAUTICA VOYAGE', 'M951' => 'LIGHT BLUE', 'M952' => 'PERRY ELLIS',
            'M965' => 'DIESEL', 'M977' => 'FIERCE', 'M981' => 'ONE MILLION', 'M1025' => 'BLEU',
            'M1044' => 'GUCCI GUILTY', 'M1049' => 'LACOSTE BLANCO', 'M1057' => 'LEGEND', 'M1058' => '212 VIP',
            'M1077' => 'HALLOWEEN', 'M1086' => 'ONE MILLION INTENSE', 'M1092' => 'EROS', 'M1093' => 'POLO RED',
            'M1095' => 'INVICTUS', 'M1108' => 'ADG BLUE', 'M1111' => 'KING OF SEDUCTION', 'M1129' => 'ADG (M1129)',
            'M1141' => 'SAUVAGE', 'M1142' => 'INVICTUS ACQUA', 'M1146' => 'CH PRIVE', 'M1160' => 'ONE MILLION LUCKY',
            'M1163' => 'ADG ABSOLU', 'M1173' => 'CREED', 'M1174' => 'BAD BOY', 'M1181' => '212 HEROES',
            'M1197' => 'LACOSTE BLANC', 'M1205' => 'TOBACO VAINILLA', 'M1207' => 'Y', 'M1212' => 'CLUB DE NUIT',
            'M1222' => 'MYSELF', 'M1223' => 'GENTLEMAN', 'M1227' => 'VALENTINO', 'M1229' => "L'IMMENSITE",
            'M1241' => '9PM', 'M1252' => 'LE MALE ELIXIR', 'M1255' => 'KING BHARARA', 'M1260' => 'IMAGINATION',

            // Dama
            'F1' => 'AIRES DEL TIEMPO', 'F88' => 'OMBRE ROSE', 'F111' => 'CHANEL 5', 'F128' => 'ETERNITY',
            'F129' => 'CAROLINA HERRERA', 'F131' => 'COCO', 'F134' => 'ANIMALE', 'F157' => '360',
            'F190' => 'COOL WATER', 'F674' => '5TA AVENIDA', 'F679' => 'CHROME', 'F717' => '212',
            'F736' => 'HALLOWEEN', 'F754' => "J'ADORE", 'F764' => "J'ADORE (F764)", 'F769' => 'DKNY',
            'F783' => 'RALPH', 'F805' => '212 ON ICE', 'F815' => 'COCO MADEMOISELLE', 'F848' => 'LIGHT BLUE',
            'F851' => 'CHANCE', 'F887' => 'AMOR AMOR', 'F920' => 'PARIS HILTON', 'F942' => 'FANTASY',
            'F960' => 'ANGELES Y DEMONIOS', 'F978' => 'BRIGHT CRYSTAL', 'F986' => 'PERRY ELLIS', 'F1000' => 'CH',
            'F1012' => 'CAN CAN', 'F1029' => 'DAISY', 'F1039' => 'ED HARDY', 'F1041' => 'MISS DIOR',
            'F1059' => 'LADY MILLION', 'F1108' => 'MEOW', 'F1116' => 'LA VIDA ES BELLA', 'F1123' => 'DAZZLE',
            'F1125' => 'SELENA GOMEZ', 'F1164' => 'SI', 'F1178' => '212 VIP ROSE', 'F1192' => 'BON BON',
            'F1226' => 'OLYMPEA', 'F1233' => 'LACOSTE ELEGANCE', 'F1240' => 'ARIANA GRANDE', 'F1244' => 'CHANCE EAU VIVE',
            'F1249' => 'GOOD GIRL', 'F1267' => 'GUCCI BLOOM', 'F1283' => 'HER', 'F1290' => 'THANK YOU NEXT',
            'F1296' => 'CHANCE TENDRE', 'F1298' => 'LIBRE', 'F1300' => 'MY WAY', 'F1305' => '212 HEROES',
            'F1319' => 'BACCARAT ROUGE', 'F1341' => 'BOMBSHELL', 'F1362' => 'GOOD GIRL BLUSH', 'F1368' => 'VALENTINO',
            'F1377' => 'YARA', 'F1402' => 'CHANCE SPLENDID', 'F1405' => 'CLOUD', 'F1410' => 'LA BOMBA',
            'F1412' => 'PLUSH VAINILLA',

            // Unisex
            'MF1' => 'LOST CHERRY', 'MF9' => 'SANTAL 33', 'MF11' => 'ODYSSEY MANDARIN',
        ];

        foreach ($aromas as $code => $name) {
            $gender = str_starts_with($code, 'MF') ? 'MF' : $code[0];

            Aroma::updateOrCreate(['code' => $code], ['name' => $name, 'gender' => $gender, 'is_active' => true]);
        }

        // Productos que se venden con fragancia (el resto: atomizadores, cremas, bolsas, balón…).
        Product::query()
            ->where(fn ($q) => $q
                ->where('name', 'like', 'CARLOS%')
                ->orWhere('name', 'like', 'IMELDA%')
                ->orWhere('name', 'like', 'TEENS%')
                ->orWhere('name', 'like', 'RELLENO%')
                ->orWhere('name', 'like', 'DESODORANTE%')
                ->orWhereIn('name', ['ESENCIEROS', 'GRAMOS EXTRAS', 'BODY MIST', 'MUESTRA 25ML', 'BIG POCKET']))
            ->update(['is_refillable' => true]);
    }
}
