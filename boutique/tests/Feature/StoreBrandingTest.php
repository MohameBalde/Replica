<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Services\ImageProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Logo et photo de couverture de la boutique (Réglages). */
class StoreBrandingTest extends TestCase
{
    use RefreshDatabase;

    private User $merchant;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->merchant = User::factory()->create();
        $this->actingAs($this->merchant)->post('/admin/boutique/creer', [
            'name' => 'NimStore', 'slug' => 'nimstore', 'whatsapp_number' => '620000000', 'city' => 'Conakry',
        ]);
        $this->store = Store::firstOrFail();
    }

    private function save(array $extra = []): TestResponse
    {
        return $this->from('/admin/reglages')->put('/admin/reglages', $extra + [
            'name' => 'NimStore', 'whatsapp_number' => '620000000', 'city' => 'Conakry', 'is_open' => '1',
        ]);
    }

    public function test_without_images_the_shop_shows_the_initial_and_no_cover(): void
    {
        $html = $this->get('/nimstore')->assertOk()->getContent();
        $this->assertStringNotContainsString('/brand/', $html);
        $this->assertMatchesRegularExpression('/<span aria-hidden="true" class="[^"]*size-14[^"]*">N<\/span>/', $html);
    }

    public function test_logo_and_cover_are_resized_and_shown_to_clients(): void
    {
        $this->get('/admin/reglages')->assertOk()->assertSee('Logo et photo de couverture')->assertSee('enctype="multipart/form-data"', false);

        $this->save([
            'logo' => UploadedFile::fake()->image('logo.png', 1000, 400),
            'cover' => UploadedFile::fake()->image('boutique.jpg', 2400, 1800),
        ])->assertRedirect('/admin/reglages')->assertSessionHasNoErrors();

        $store = $this->store->fresh();
        $disk = Storage::disk('public');
        $this->assertStringStartsWith("stores/{$store->id}/brand/", $store->logo_path);
        $this->assertSame([320, 320], array_slice(getimagesizefromstring($disk->get($store->logo_path)), 0, 2));
        $this->assertSame([1200, 480], array_slice(getimagesizefromstring($disk->get($store->cover_path)), 0, 2));

        auth()->logout();
        $this->get('/nimstore')->assertOk()
            ->assertSee($store->logoUrl(), false)
            ->assertSee($store->coverUrl(), false)
            // Lien collé dans WhatsApp : l'aperçu montre la couverture.
            ->assertSee('<meta property="og:image" content="'.asset('storage/'.ImageProcessor::previewPath($store->cover_path)).'">', false);
    }

    public function test_a_wide_logo_is_never_cut(): void
    {
        // Logo tout rouge en 2:1 : bandes blanches en haut et en bas, rouge jusqu'aux bords à gauche et à droite.
        $image = imagecreatetruecolor(600, 300);
        imagefill($image, 0, 0, 0xFF0000);
        ob_start();
        imagepng($image);
        $this->save(['logo' => UploadedFile::fake()->createWithContent('logo.png', (string) ob_get_clean())])->assertSessionHasNoErrors();

        $logo = imagecreatefromstring(Storage::disk('public')->get($this->store->fresh()->logo_path));
        $green = fn (int $x, int $y) => imagecolorat($logo, $x, $y) >> 8 & 0xFF;
        $this->assertGreaterThan(240, $green(160, 20), 'blanc au-dessus');
        $this->assertLessThan(40, $green(6, 160), 'le bord gauche du logo est gardé');
        $this->assertLessThan(40, $green(313, 160), 'le bord droit du logo est gardé');
    }

    public function test_a_small_portrait_photo_still_makes_a_wide_cover(): void
    {
        $this->save(['cover' => UploadedFile::fake()->image('x.jpg', 600, 1000)])->assertSessionHasNoErrors();
        $size = getimagesizefromstring(Storage::disk('public')->get($this->store->fresh()->cover_path));
        $this->assertSame([600, 240], [$size[0], $size[1]]);
    }

    public function test_replacing_or_removing_an_image_deletes_the_old_file(): void
    {
        $disk = Storage::disk('public');
        $this->save(['logo' => UploadedFile::fake()->image('a.png', 300, 300), 'cover' => UploadedFile::fake()->image('b.jpg', 1500, 900)]);
        $first = $this->store->fresh();
        $this->get('/nimstore')->assertOk(); // crée l'aperçu JPEG de la couverture
        $disk->assertExists(ImageProcessor::previewPath($first->cover_path));

        // Une nouvelle image gagne sur la case « Retirer ».
        $this->save(['logo' => UploadedFile::fake()->image('c.png', 300, 300), 'remove_logo' => '1', 'remove_cover' => '1'])->assertSessionHasNoErrors();
        $second = $this->store->fresh();
        $this->assertNotNull($second->logo_path);
        $this->assertNotSame($first->logo_path, $second->logo_path);
        $this->assertNull($second->cover_path);
        $disk->assertMissing([$first->logo_path, $first->cover_path, ImageProcessor::previewPath($first->cover_path)]);
        $disk->assertExists($second->logo_path);

        // Enregistrer sans toucher aux images ne change rien.
        $this->save(['name' => 'NimStore 2'])->assertSessionHasNoErrors();
        $this->assertSame($second->logo_path, $this->store->fresh()->logo_path);
        $this->assertSame('NimStore 2', $this->store->fresh()->name);
    }

    public function test_only_real_photos_are_accepted(): void
    {
        $this->save(['logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors(['logo' => 'Ce fichier n\'est pas une photo.']);
        $this->save(['cover' => UploadedFile::fake()->image('x.jpg')->size(9000)])
            ->assertSessionHasErrors(['cover' => 'Photo trop lourde (8 Mo maximum).']);
        $this->save(['logo' => UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;')])->assertSessionHasErrors('logo');
        $this->assertNull($this->store->fresh()->logo_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_logo_appears_on_the_invoice_and_the_status_image(): void
    {
        $this->save(['logo' => UploadedFile::fake()->image('a.png', 300, 300)]);
        $store = $this->store->fresh();

        $this->post('/admin/produits', ['name' => 'Baskets', 'price' => '150000'])->assertSessionHasNoErrors();
        $this->post('/nimstore/panier', ['variant_id' => $store->products()->firstOrFail()->variants()->value('id'), 'quantity' => 1]);
        $this->post('/nimstore/commande', [
            'name' => 'Awa', 'phone' => '621 00 00 01',
            'delivery_method_id' => $store->deliveryMethods()->where('type', 'pickup')->value('id'),
            'payment_method_id' => $store->paymentMethods()->where('type', 'cash_on_delivery')->value('id'),
        ])->assertSessionHasNoErrors();
        $order = $store->orders()->firstOrFail();
        $this->get("/admin/commandes/{$order->id}/facture")->assertOk()->assertSee($store->logoUrl(), false);
        $this->get(route('invoice.show', $order))->assertOk()->assertSee($store->logoUrl(), false);

        $this->get('/admin')->assertOk()->assertSee($store->logoUrl(), false);
        $withLogo = $this->get('/admin/partager/image')->assertOk()->getContent();
        $this->save(['remove_logo' => '1']);
        $this->assertNotSame(md5($withLogo), md5($this->get('/admin/partager/image')->assertOk()->getContent()));
        [$w, $h] = getimagesizefromstring($withLogo);
        $this->assertSame([1080, 1920], [$w, $h]);
    }

    public function test_deleting_the_account_deletes_the_images(): void
    {
        $this->save(['logo' => UploadedFile::fake()->image('a.png', 300, 300), 'cover' => UploadedFile::fake()->image('b.jpg', 1500, 900)]);
        $this->assertCount(2, Storage::disk('public')->allFiles());
        $this->delete(route('admin.account.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
