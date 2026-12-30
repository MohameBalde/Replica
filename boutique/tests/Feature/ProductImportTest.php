<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Support\ProductSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    use RefreshDatabase;

    private User $merchant;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->post('/inscription', ['name' => 'Aïssatou', 'phone' => '620 11 22 33', 'password' => 'motdepasse', 'password_confirmation' => 'motdepasse']);
        $this->post('/admin/boutique/creer', ['name' => 'NimStore', 'slug' => 'nimstore', 'whatsapp_number' => '620 11 22 33', 'city' => 'Conakry']);
        $this->merchant = User::where('phone', '224620112233')->firstOrFail();
        $this->store = Store::where('slug', 'nimstore')->firstOrFail();
        $this->store->forceFill(['plan' => 'merchant', 'plan_expires_at' => now()->addMonth()])->save();
        $this->actingAs($this->merchant);
    }

    /** Colle une liste et renvoie l'adresse de la page de vérification. */
    private function paste(string $text): string
    {
        return $this->post('/admin/produits/importer', ['text' => $text])->assertSessionHasNoErrors()->assertRedirect()->headers->get('Location');
    }

    private function upload(string $name, string $content)
    {
        return $this->from('/admin/produits/importer')->post('/admin/produits/importer', ['file' => UploadedFile::fake()->createWithContent($name, $content)]);
    }

    private function excel(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'test');
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow($row instanceof Row ? $row : Row::fromValues($row));
        }
        $writer->close();
        // Excel garde le résultat d'une formule à côté d'elle ; cette bibliothèque ne l'écrit pas.
        $zip = new \ZipArchive;
        $zip->open($path);
        $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('<f>100000+80000</f>', '<f>100000+80000</f><v>180000</v>', $zip->getFromName('xl/worksheets/sheet1.xml')));
        $zip->close();

        return tap(file_get_contents($path), fn () => unlink($path));
    }

    private function product(string $name): ?Product
    {
        return $this->store->products()->with('variants', 'category')->where('name', $name)->first();
    }

    public function test_a_pasted_list_is_shown_before_anything_is_saved(): void
    {
        $url = $this->paste("Baskets blanches ; 350 000 ; 12\n\nSac en wax;180.000\n");
        $this->assertSame(0, $this->store->products()->count());
        $this->get($url)->assertOk()->assertSee('Baskets blanches')->assertSee('350 000 GNF')->assertSee('Ajouter 2 produits');

        $this->post($url, ['visible' => '1'])->assertRedirect('/admin/produits?photo=sans')->assertSessionHas('status', '2 produits ajoutés. Ajoutez maintenant leurs photos : touchez un produit.');
        $shoes = $this->product('Baskets blanches');
        $this->assertSame([350000, 12, true, true], [$shoes->variants[0]->price, $shoes->variants[0]->stock, $shoes->track_stock, $shoes->is_visible]);
        $this->assertSame([180000, null, false], [($bag = $this->product('Sac en wax'))->variants[0]->price, $bag->variants[0]->stock, $bag->track_stock]);
        $this->assertSame(1, StockMovement::where('store_id', $this->store->id)->count());
        // La vitrine suit l'ordre de la liste.
        $this->get('/nimstore')->assertSeeInOrder(['Baskets blanches', 'Sac en wax']);

        // Deuxième appui : rien de plus.
        $this->post($url, ['visible' => '1'])->assertRedirect('/admin/produits/importer');
        $this->get($url)->assertRedirect('/admin/produits/importer');
        $this->assertSame(2, $this->store->products()->count());
    }

    public function test_whatsapp_style_lines_are_understood(): void
    {
        $rows = ProductSheet::fromText("• *Baskets* - 350 000 GNF\n2) T-shirt : 50.000\niPhone 13, 2 500 000 fg\nMontre = 95000\nSac sans prix\n");
        $this->assertSame([['Baskets', '350 000 GNF'], ['T-shirt', '50.000'], ['iPhone 13', '2 500 000 fg'], ['Montre', '95000'], ['Sac sans prix', '']],
            array_map(fn ($r) => [$r['name'], $r['price']], $rows));
        $this->assertSame([350000, 50000, 2500000, 95000, null], array_map(fn ($r) => ProductSheet::number($r['price']), $rows));

        // « iPhone 13 250 000 » : on ne devine pas, on demande un séparateur.
        $this->get($this->paste("Baskets - 350 000\niPhone 13 250 000"))->assertSee('Ligne 2, « iPhone 13 250 000 »')->assertSee('il manque le prix');
        // Un guillemet de pouces ne casse pas la ligne, ni les suivantes.
        $rows = ProductSheet::fromText("Écran 24\" ; 500000 ; 2\nClavier ; 60000 ; 4");
        $this->assertSame([['Écran 24"', '500000', '2'], ['Clavier', '60000', '4']], array_map(fn ($r) => [$r['name'], $r['price'], $r['stock']], $rows));
    }

    public function test_an_excel_csv_with_titles_sizes_and_categories(): void
    {
        // CSV d'Excel en français : point-virgule, Windows-1252, un titre au-dessus, colonnes dans le désordre.
        $csv = "Liste NimStore;;;;;\r\nCatégorie;Désignation;Taille;Couleur;Prix (GNF);Qté;Description\r\n"
            ."Chaussures;Baskets;41;Noir;350 000,00;3;\"Cuir ;\r\nsemelle souple\"\r\nChaussures;Baskets;42;Noir;;5;\r\nSacs;Sac d'été;;;180 000;;\r\n";
        $url = $this->upload('liste.csv', mb_convert_encoding($csv, 'Windows-1252', 'UTF-8'))->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('41 / Noir, 42 / Noir')->assertSee('8 en stock')->assertSee('Nouvelles catégories : Chaussures, Sacs.');
        $this->post($url)->assertSessionHasNoErrors();

        $shoes = $this->product('Baskets');
        $this->assertSame([['41 / Noir', 350000, 3], ['42 / Noir', 350000, 5]], $shoes->variants->map(fn ($v) => [$v->name, $v->price, $v->stock])->all());
        $this->assertSame(['Chaussures', "Cuir ;\nsemelle souple", false], [$shoes->category->name, $shoes->description, $shoes->is_visible]);
        $this->assertNotNull($this->product('Sac d\'été'));
        $this->assertSame(2, $this->store->categories()->count());
    }

    public function test_a_comma_file_from_google_sheets_and_a_merged_name(): void
    {
        $rows = ProductSheet::fromText("Nom,Prix,Stock,Choix,Description\nBaskets,\"350,000\",3,41,Coton ; doux\n,,5,42,");
        $this->assertSame(['Baskets', '350,000', '41', 'Coton ; doux'], [$rows[0]['name'], $rows[0]['price'], $rows[0]['choice'], $rows[0]['description']]);

        // Nom écrit une seule fois (cellules fusionnées) : la taille d'en dessous suit.
        $this->post($this->paste("Nom;Prix;Stock;Choix\nBaskets;350000;3;41\n;;5;42"));
        $this->assertSame(['41', '42'], $this->product('Baskets')->variants->pluck('name')->all());
    }

    public function test_an_excel_file_is_read_with_its_numbers_and_formulas(): void
    {
        $file = $this->excel([
            ['Ma boutique'], [],
            ['Produit', 'Prix de vente', 'Quantité'],
            ['Baskets', 350000.0, 12],
            new Row([new StringCell('Sac', null), new FormulaCell('=100000+80000', null), new StringCell('', null)]),
            [], [2024, '95 000', 1],
            ['Montre', 'cher', 1],
        ]);
        $url = $this->upload('liste.xlsx', $file)->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('Ajouter 3 produits')->assertSee('Ligne 8, « Montre » : prix illisible (« cher »)');
        $this->post($url, ['visible' => '1']);
        $this->assertSame([350000, 180000, 95000], array_map(fn ($n) => $this->product($n)->variants[0]->price, ['Baskets', 'Sac', '2024']));
    }

    public function test_unreadable_files_get_a_clear_answer(): void
    {
        $this->upload('photo.jpg', "\xFF\xD8\xFF\xE0\0\0JFIF")->assertSessionHasErrors(['file' => 'Ce fichier n\'est pas une liste. Choisissez un fichier Excel (.xlsx) ou CSV.']);
        $this->upload('vieux.xls', "\xD0\xCF\x11\xE0\xA1\xB1")->assertSessionHasErrors('file');
        $this->upload('casse.xlsx', "PK\x03\x04 pas un classeur")->assertSessionHasErrors('file');
        // Fichiers piégés : 60 Mo une fois ouvert, ou des milliers d'éléments. Refusés sans être lus.
        foreach (['gros.xlsx' => [1, 60 * 1024 * 1024], 'nombreux.xlsx' => [2001, 1]] as $name => [$files, $bytes]) {
            $path = tempnam(sys_get_temp_dir(), 'test');
            $zip = new \ZipArchive;
            $zip->open($path, \ZipArchive::OVERWRITE);
            for ($i = 0; $i < $files; $i++) {
                $zip->addFromString("xl/$i.xml", str_repeat('0', $bytes));
            }
            $zip->close();
            $this->upload($name, file_get_contents($path))->assertSessionHasErrors(['file' => 'Ce fichier est trop gros. Gardez seulement la feuille des produits, sans images.']);
            unlink($path);
        }
        $this->upload('vide.csv', "\n\n")->assertSessionHasErrors(['file' => 'Cette liste est vide.']);
        $this->upload('texte.csv', "Bonjour, voici ma liste\nMerci, à bientôt")->assertSessionHasErrors('file');
        $this->upload('long.csv', "Nom;Prix\n".str_repeat("Baskets;1000\n", 501))->assertSessionHasErrors('file');
        $this->from('/admin/produits/importer')->post('/admin/produits/importer', [])->assertSessionHasErrors(['text' => 'Collez votre liste, ou choisissez un fichier.']);
        $this->get('/admin/produits/importer')->assertOk()->assertSee('Collez votre liste, ou choisissez un fichier.');
    }

    public function test_a_bad_line_blocks_its_product_only(): void
    {
        $long = str_repeat('a', 151);
        $url = $this->paste("Nom;Prix;Stock;Choix\nBon;1000;;\nSans prix;;4;\nZéro;0;;\nBaskets;1000;2;41\nBaskets;abc;2;42\nDouble;1000;;\nDouble;2000;;\nSac;1000;-3;\nRobe;1000;1;M\nrobe;1000;1;m\n;500;;\n$long;1000;;");
        $page = $this->get($url)->assertOk()->assertSee('Ajouter 1 produit')->assertSee('8 lignes à corriger');
        foreach (['Ligne 3, « Sans prix » : il manque le prix.', 'Ligne 4, « Zéro » : le prix est à 0.', 'Ligne 6, « Baskets » : prix illisible (« abc »)', 'Ligne 7, « Double » : écrit 2 fois.',
            'Ligne 9, « Sac » : stock illisible', 'Ligne 11, « Robe » : le choix « m » est écrit deux fois.', 'Ligne 12 : il manque le nom du produit.', 'nom trop long'] as $text) {
            $page->assertSee($text);
        }
        $this->post($url, ['visible' => '1']);
        $this->assertSame(['Bon'], $this->store->products()->pluck('name')->all());
    }

    public function test_the_download_comes_back_with_new_prices(): void
    {
        $this->post($this->paste("Nom;Prix;Stock;Choix;Catégorie;Description\n=1+1;1000;;;;\nBaskets;350000;3;41;Chaussures;Belles\nBaskets;350000;5;42;;"), ['visible' => '1']);
        $path = $this->get('/admin/produits/export')->assertOk()->baseResponse->getFile()->getRealPath();
        $content = file_get_contents($path);

        // Renvoyé tel quel : aucun changement, et le nom qui ressemble à une formule est resté un texte.
        $zip = new \ZipArchive;
        $zip->open($path);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('=1+1', $sheet);
        $this->assertStringNotContainsString('<f>', $sheet);
        $url = $this->upload('mes-produits.xlsx', $content)->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('2 déjà dans votre boutique, sans changement')->assertDontSee('Enregistrer les changements');

        // Prix changés, une vente entre-temps : le stock n'est remplacé que si le commerçant le demande.
        $this->product('Baskets')->variants[0]->update(['stock' => 1]);
        $list = "Nom;Prix;Stock;Choix;Catégorie\nbaskets;320 000;3;41;Soldes\nBaskets;320000;5;42;\nBaskets;320000;2;43;";
        $url = $this->paste($list);
        $this->get($url)->assertSee('Prix : 350 000 → 320 000')->assertSee('Stock (41) : 1 → 3')->assertSee('Nouveau choix : 43')->assertSee('Catégorie : Soldes');
        $this->post($url, ['update' => '1'])->assertSessionHas('status', '1 produit modifié.');
        $shoes = $this->product('Baskets');
        $this->assertSame([['41', 320000, 1], ['42', 320000, 5], ['43', 320000, 2]], $shoes->variants->map(fn ($v) => [$v->name, $v->price, $v->stock])->all());
        $this->assertSame(['Soldes', 'Belles', true], [$shoes->category->name, $shoes->description, $shoes->is_visible]);

        // L'inverse : le stock seul.
        $this->post($this->paste("Nom;Prix;Stock;Choix\nBaskets;999;9;41"), ['stock' => '1']);
        $this->assertSame([320000, 9], [($v = $this->product('Baskets')->variants[0])->price, $v->stock]);
        $this->assertSame(8, (int) StockMovement::where('variant_id', $v->id)->latest('id')->value('delta'));

        // Rien d'accepté : rien d'écrit.
        $this->post($this->paste("Nom;Prix;Stock;Choix\nBaskets;111;7;41"))->assertSessionHas('status', 'Rien à enregistrer.');
        $this->assertSame([320000, 9], [($v = $this->product('Baskets')->variants[0])->price, $v->stock]);
    }

    public function test_known_products_are_never_guessed(): void
    {
        $this->post('/admin/produits', ['name' => 'Simple', 'price' => '1000']);
        $this->post('/admin/produits', ['name' => 'Tailles', 'price' => '1000', 'variants' => [['name' => 'M', 'stock' => '2'], ['name' => 'L', 'stock' => '3']]]);
        $this->post('/admin/produits', ['name' => 'Gros', 'price' => '1000', 'bulk' => [['min' => '6', 'price' => '800']]])->assertSessionHasNoErrors();
        $this->post('/admin/produits', ['name' => 'Jumeau', 'price' => '1000']);
        $this->post('/admin/produits', ['name' => 'jumeau', 'price' => '1000']);
        $url = $this->paste("Nom;Prix;Stock;Choix\nSimple;1500;;M\nTailles;;9;\nGros;700;;\nJumeau;500;;");
        $this->get($url)->assertOk()->assertSee('4 lignes à corriger')->assertSee('pas de tailles')->assertSee('une ligne par choix')->assertSee('prix de gros')->assertSee('plusieurs produits');

        // Un prix sans taille vaut pour toutes ; un stock donné pour la première fois commence le suivi.
        $this->post($this->paste("Nom;Prix;Stock\nTailles;1200;\nSimple;;4"), ['update' => '1', 'stock' => '1'])->assertSessionHas('status', '2 produits modifiés.');
        $this->assertSame([1200, 1200], $this->product('Tailles')->variants->pluck('price')->all());
        $this->assertSame([true, 4], [($p = $this->product('Simple'))->track_stock, $p->variants[0]->stock]);
    }

    public function test_the_plan_limit_is_kept(): void
    {
        $this->store->forceFill(['plan' => 'free', 'plan_expires_at' => null])->save();
        $this->post('/admin/produits', ['name' => 'Déjà là', 'price' => '1000']);
        $list = collect(range(1, 16))->map(fn ($i) => "Produit $i ; ".(1000 + $i))->implode("\n");
        $url = $this->paste($list);
        $this->get($url)->assertSee('Ajouter 14 produits')->assertSee('Votre formule permet 15 produits : 2 ne seront pas ajoutés (Produit 15, Produit 16).');
        $this->post($url, ['visible' => '1']);
        $this->assertSame(15, $this->store->products()->count());
        $this->assertNull($this->product('Produit 15'));
        $this->get('/admin/produits/importer')->assertSee('Votre formule permet 15 produits ; vous en avez 15.');
    }

    public function test_a_list_belongs_to_one_store(): void
    {
        $url = $this->paste('Baskets ; 1000');
        $other = User::factory()->create(['phone' => '224629999999']);
        $this->actingAs($other)->post('/admin/boutique/creer', ['name' => 'Autre', 'slug' => 'autre', 'whatsapp_number' => '629 99 99 99', 'city' => 'Labé']);
        $this->get($url)->assertRedirect('/admin/produits/importer');
        $this->post($url)->assertRedirect('/admin/produits/importer');
        $this->assertSame(0, Product::count());
        auth()->logout();
        $this->get('/admin/produits/export')->assertRedirect('/connexion');
    }

    public function test_many_products_with_the_same_address_stay_fast(): void
    {
        // Noms sans lettres latines : même adresse de base « produit ».
        $list = collect(range(1, 300))->map(fn ($i) => 'ߒߞߏ '.str_repeat('߁', $i % 140 + 1).($i > 140 ? 'ߊ' : '').($i > 280 ? 'ߋ' : '').' ; 1000')->implode("\n");
        $url = $this->paste($list);
        $queries = 0;
        \DB::listen(function () use (&$queries) {
            $queries++;
        });
        $this->post($url, ['visible' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(300, $this->store->products()->count());
        $this->assertLessThan(300 * 5, $queries);
    }

    public function test_the_empty_template_never_becomes_products(): void
    {
        $content = file_get_contents($this->get('/admin/produits/modele')->assertOk()->baseResponse->getFile()->getRealPath());
        $this->upload('modele.xlsx', $content)->assertSessionHasErrors(['file' => 'Cette liste est vide.']);
    }

    public function test_search_and_missing_photos(): void
    {
        $this->post($this->paste(collect(range(1, 9))->map(fn ($i) => "Article $i ; 1000")->push('Robe d\'été ; 2000')->implode("\n")), ['visible' => '1']);
        $this->store->products()->where('name', 'Article 1')->first()->images()->create(['path' => 'a.webp', 'thumb_path' => 'b.webp', 'position' => 1]);
        $this->get('/admin/produits')->assertSee('Sans photo (9)')->assertSee('Tous (10)');
        $this->get('/admin/produits?photo=sans')->assertSee('Article 2')->assertDontSee('Article 1<', false);
        $this->get('/admin/produits?q=ETE+robe')->assertSee('Robe d\'été')->assertDontSee('Article 2');
        $this->get('/admin/produits?q=zzz')->assertSee('Aucun produit trouvé.');
        $this->get('/admin/produits?q[]=a')->assertOk();
    }
}
