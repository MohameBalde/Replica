<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    private User $merchant;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->merchant = User::factory()->create();
        $this->store = new Store(['name' => 'NimStore', 'slug' => 'nimstore', 'whatsapp_number' => '224620000000']);
        $this->store->user()->associate($this->merchant)->save();
    }

    public function test_photos_are_compressed_to_webp_with_thumbnail(): void
    {
        $photo = UploadedFile::fake()->image('basket.jpg', 3000, 2000)->size(4000);

        $this->actingAs($this->merchant)->post('/admin/produits', [
            'name' => 'Baskets', 'price' => '350 000', 'photos' => [$photo],
        ])->assertSessionHasNoErrors();

        $image = Product::firstOrFail()->images()->firstOrFail();
        Storage::disk('public')->assertExists([$image->path, $image->thumb_path]);
        $this->assertStringEndsWith('.webp', $image->path);

        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($image->path));
        $this->assertSame([1080, 720], [$w, $h]);
        [$tw, $th] = getimagesizefromstring(Storage::disk('public')->get($image->thumb_path));
        $this->assertSame([400, 400], [$tw, $th]);

        $this->get('/nimstore')->assertSee($image->thumb_path);
    }

    public function test_non_image_and_too_many_photos_are_refused(): void
    {
        $this->actingAs($this->merchant)->post('/admin/produits', [
            'name' => 'X', 'price' => '1000', 'photos' => [UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')],
        ])->assertSessionHasErrors('photos.0');

        $six = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", 50, 50), range(1, 11));
        $this->actingAs($this->merchant)->post('/admin/produits', ['name' => 'X', 'price' => '1000', 'photos' => $six])
            ->assertSessionHasErrors('photos');
        $this->assertSame(0, Product::count());
    }

    public function test_removing_a_photo_deletes_the_files(): void
    {
        $this->actingAs($this->merchant)->post('/admin/produits', [
            'name' => 'Baskets', 'price' => '1000', 'photos' => [UploadedFile::fake()->image('a.jpg', 100, 100)],
        ]);
        $product = Product::firstOrFail();
        $image = $product->images()->firstOrFail();

        $this->actingAs($this->merchant)->put("/admin/produits/{$product->id}", [
            'name' => 'Baskets', 'price' => '1000', 'is_visible' => '1', 'remove_images' => [$image->id],
        ])->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing([$image->path, $image->thumb_path]);
        $this->assertSame(0, $product->images()->count());
    }

    public function test_variants_with_their_own_price_and_stock(): void
    {
        $this->actingAs($this->merchant)->post('/admin/produits', [
            'name' => 'Survêtement', 'price' => '250 000',
            'variants' => [
                ['name' => 'M', 'price' => '', 'stock' => '3'],
                ['name' => 'L', 'price' => '260 000', 'stock' => ''],
                ['name' => '', 'price' => '', 'stock' => ''], // ligne vide ignorée
            ],
        ])->assertSessionHasNoErrors();

        $product = Product::with('variants')->firstOrFail();
        $this->assertTrue($product->track_stock);
        $this->assertSame(['M', 'L'], $product->variants->pluck('name')->all());
        $this->assertSame([250000, 260000], $product->variants->pluck('price')->all());
        $this->assertSame([3, 0], $product->variants->pluck('stock')->all()); // stock vide = 0 quand on suit le stock

        // Côté client : L est épuisé, M sélectionné, prix de M affiché.
        $this->get("/nimstore/p/{$product->slug}")->assertOk()
            ->assertSee('Choisissez')->assertSee('250 000 GNF')->assertSee('(épuisé)', false);

        // Mise à jour : on renomme M, on supprime L, on ajoute XL.
        [$m, $l] = $product->variants;
        $this->actingAs($this->merchant)->put("/admin/produits/{$product->id}", [
            'name' => 'Survêtement', 'price' => '250 000', 'is_visible' => '1',
            'variants' => [
                ['id' => $m->id, 'name' => 'Taille M', 'price' => '', 'stock' => '5'],
                ['id' => $l->id, 'name' => '', 'price' => '', 'stock' => ''],
                ['id' => '', 'name' => 'XL', 'price' => '', 'stock' => '1'],
            ],
        ])->assertSessionHasNoErrors();

        $variants = $product->variants()->get();
        $this->assertSame(['Taille M', 'XL'], $variants->pluck('name')->all());
        $this->assertSame($m->id, $variants[0]->id);
        $this->assertSame(5, $variants[0]->stock);
        $this->assertDatabaseHas('stock_movements', ['variant_id' => $m->id, 'delta' => 2, 'reason' => 'adjust']);
    }

    public function test_duplicate_variant_names_are_refused(): void
    {
        $this->actingAs($this->merchant)->post('/admin/produits', [
            'name' => 'X', 'price' => '1000', 'variants' => [['name' => '42'], ['name' => '42']],
        ])->assertSessionHasErrors();
        $this->assertSame(0, Product::count());
    }

    public function test_cannot_edit_another_merchant_product(): void
    {
        $this->actingAs($this->merchant)->post('/admin/produits', ['name' => 'Baskets', 'price' => '1000']);
        $product = Product::firstOrFail();

        $other = User::factory()->create();
        (new Store(['name' => 'B', 'slug' => 'b-shop', 'whatsapp_number' => '224621111111']))->user()->associate($other)->save();

        $this->actingAs($other)->get("/admin/produits/{$product->id}")->assertNotFound();
        $this->actingAs($other)->put("/admin/produits/{$product->id}", ['name' => 'Volé', 'price' => '1'])->assertNotFound();
        $this->assertSame('Baskets', $product->fresh()->name);
    }

    /** @return list<string> */
    private function photosOf(Product $product): array
    {
        return $product->images()->pluck('path')->all();
    }

    private function color(string $path): array
    {
        $image = imagecreatefromstring(Storage::disk('public')->get($path));
        $rgb = imagecolorsforindex($image, imagecolorat($image, intdiv(imagesx($image), 2), intdiv(imagesy($image), 2)));

        return [intdiv($rgb['red'], 128), intdiv($rgb['green'], 128), intdiv($rgb['blue'], 128)];
    }

    private function photo(int $r, int $g, int $b, int $w = 300, int $h = 300): UploadedFile
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, imagecolorallocate($image, $r, $g, $b));
        $path = tempnam(sys_get_temp_dir(), 'photo');
        imagejpeg($image, $path, 90);

        return new UploadedFile($path, 'image.jpg', 'image/jpeg', null, true); // même nom que l'appareil photo, toujours
    }

    public function test_each_product_keeps_its_own_photo(): void
    {
        $this->actingAs($this->merchant);
        foreach ([['Rouge', 255, 0, 0], ['Vert', 0, 255, 0], ['Bleu', 0, 0, 255]] as [$name, $r, $g, $b]) {
            $this->post('/admin/produits', ['name' => $name, 'price' => '1000', 'photos' => [$this->photo($r, $g, $b)]])->assertSessionHasNoErrors();
        }
        $products = Product::orderBy('id')->get();
        $this->assertSame([[1, 0, 0], [0, 1, 0], [0, 0, 1]], $products->map(fn ($p) => $this->color($p->images()->value('path')))->all());
        $list = $this->get('/admin/produits')->assertOk();
        $shop = $this->get('/nimstore')->assertOk();
        foreach ($products as $product) {
            $thumb = $product->images()->value('thumb_path');
            $list->assertSee($thumb);
            $shop->assertSee($thumb);
        }
    }

    public function test_the_page_keeps_everything_when_the_form_is_sent_in_the_background(): void
    {
        $this->actingAs($this->merchant);
        $send = fn (array $data, string $url = '/admin/produits') => $this->withHeaders(['Accept' => 'application/json', 'X-Garder-Formulaire' => '1'])->post($url, $data);

        // Prix oublié : des erreurs à afficher sur place, aucun produit, aucun fichier.
        $send(['name' => 'Baskets', 'price' => '', 'photos' => [$this->photo(255, 0, 0)]])->assertStatus(422)->assertJsonPath('errors.price.0', 'Indiquez le prix en GNF.');
        $this->assertSame(0, Product::count());
        $this->assertSame([], Storage::disk('public')->allFiles());

        $send(['name' => 'Baskets', 'price' => '1000', 'photos' => [$this->photo(255, 0, 0)]])->assertOk()->assertExactJson(['redirect' => url('/admin/produits')]);
        $product = Product::firstOrFail();
        $this->flushHeaders();
        $this->get('/admin/produits')->assertSee('Produit ajouté.')->assertSee('« Baskets » est dans votre boutique.', false)
            ->assertSee('Partager sur WhatsApp')->assertSee('/nimstore/p/baskets?src=whatsapp');
        $this->get('/admin/produits')->assertDontSee('est dans votre boutique.');

        // Sans l'en-tête, rien ne change : une redirection normale.
        $this->put("/admin/produits/{$product->id}", ['name' => 'Baskets', 'price' => '1000', 'is_visible' => '1'])->assertRedirect('/admin/produits');
    }

    public function test_add_another_opens_an_empty_form_in_the_same_category(): void
    {
        $this->actingAs($this->merchant)->post('/admin/produits', ['name' => 'Baskets', 'price' => '1000', 'category' => 'Chaussures', 'again' => '1',
            'photos' => [$this->photo(255, 0, 0)]])->assertRedirect('/admin/produits/creer?categorie=Chaussures');
        $page = $this->get('/admin/produits/creer?categorie=Chaussures')->assertSee('« Baskets » est ajouté.', false)->assertSee('value="Chaussures"', false);
        $page->assertDontSee('value="Baskets"', false)->assertDontSee('data-id=', false);
    }

    public function test_a_retry_after_a_lost_connection_does_not_add_the_product_twice(): void
    {
        $this->actingAs($this->merchant);
        $data = ['form_key' => 'b7c1d2e3-0000-4000-8000-123456789abc', 'name' => 'Baskets', 'price' => '1000'];
        $this->post('/admin/produits', $data + ['photos' => [$this->photo(255, 0, 0)]])->assertRedirect('/admin/produits');
        $this->post('/admin/produits', $data + ['photos' => [$this->photo(255, 0, 0)]])->assertRedirect('/admin/produits')->assertSessionHas('added', Product::value('id'));
        $this->assertSame(1, Product::count());
        // Ancien formulaire ressorti par « Retour » puis modifié : c'est un autre produit.
        $this->post('/admin/produits', ['name' => 'Sandales'] + $data)->assertRedirect('/admin/produits');
        $this->assertSame(['Baskets', 'Sandales'], Product::orderBy('id')->pluck('name')->all());
    }

    public function test_photos_follow_the_chosen_order_and_a_new_one_can_come_first(): void
    {
        $this->actingAs($this->merchant)->post('/admin/produits', ['name' => 'Sac', 'price' => '1000', 'order' => ['new:1', 'new:0'],
            'photos' => [$this->photo(255, 0, 0), $this->photo(0, 255, 0)]]);
        $product = Product::firstOrFail();
        $this->assertSame([[0, 1, 0], [1, 0, 0]], array_map($this->color(...), $this->photosOf($product)));
        [$green, $red] = $product->images()->pluck('id')->all();

        // Nouvelle photo devant, verte retirée, jetons inconnus ignorés.
        $this->put("/admin/produits/{$product->id}", ['name' => 'Sac', 'price' => '1000', 'is_visible' => '1', 'remove_images' => [$green],
            'order' => ['new:0', 'id:999999', 'id:'.$red, 'n\'importe quoi', ['x']], 'photos' => [$this->photo(0, 0, 255)]])->assertSessionHasNoErrors();
        $this->assertSame([[0, 0, 1], [1, 0, 0]], array_map($this->color(...), $this->photosOf($product)));
        $this->assertSame([1, 2], $product->images()->pluck('position')->all());
        $this->assertCount(4, Storage::disk('public')->allFiles()); // 2 photos, 2 vignettes : rien ne traîne
        $this->get('/nimstore')->assertSee($product->images()->value('thumb_path'));
    }

    public function test_an_unreadable_photo_never_leaves_a_product_without_photo(): void
    {
        // En-tête correct, contenu abîmé : getimagesize l'accepte, le décodeur non.
        $path = tempnam(sys_get_temp_dir(), 'photo');
        file_put_contents($path, "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 500, 500)."\x08\x02\x00\x00\x00".pack('N', 0).'abime');
        $broken = new UploadedFile($path, 'abimee.png', 'image/png', null, true);
        $this->actingAs($this->merchant)->post('/admin/produits', ['name' => 'Sac', 'price' => '1000', 'photos' => [$this->photo(255, 0, 0), $broken]])
            ->assertSessionHasErrors(['photos.1' => 'La photo 2 est illisible. Retirez-la ou choisissez-en une autre.']);
        $this->assertSame(0, Product::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_phone_photos_are_upright_and_impossible_ones_are_explained(): void
    {
        $this->actingAs($this->merchant);
        $heic = UploadedFile::fake()->createWithContent('IMG_001.HEIC', "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic");
        $this->post('/admin/produits', ['name' => 'Sac', 'price' => '1000', 'photos' => [$heic]])->assertSessionHasErrors('photos.0');
        $this->assertStringContainsString('HEIC', session('errors')->first('photos.0'));

        // 200 mégapixels annoncés : refusé avant d'être ouvert (le serveur n'a que 1 Go de mémoire).
        $path = tempnam(sys_get_temp_dir(), 'photo');
        file_put_contents($path, "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 16000, 12500)."\x08\x02\x00\x00\x00".pack('N', 0));
        $this->post('/admin/produits', ['name' => 'Sac', 'price' => '1000', 'photos' => [new UploadedFile($path, 'geante.png', 'image/png', null, true)]])
            ->assertSessionHasErrors(['photos.0' => 'Cette photo est trop grande. Envoyez-en une capture d\'écran, ou baissez la taille dans votre appareil photo.']);

        // Photo prise debout, enregistrée couchée (EXIF 6) : 3000 x 2000 devient 720 x 1080.
        $file = $this->photo(200, 50, 50, 3000, 2000);
        $jpeg = file_get_contents($file->getRealPath());
        $exif = "Exif\0\0MM\0\x2a\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
        file_put_contents($file->getRealPath(), substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));
        $this->post('/admin/produits', ['name' => 'Sac', 'price' => '1000', 'photos' => [$file]])->assertSessionHasNoErrors();
        $this->assertSame([720, 1080], array_slice(getimagesizefromstring(Storage::disk('public')->get(Product::firstOrFail()->images()->value('path'))), 0, 2));
    }
}
