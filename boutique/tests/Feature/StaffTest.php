<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Support\Plans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Comptes employés (formule Pro) : invitation, pages ouvertes et fermées, historique, départ. */
class StaffTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->owner, $this->store] = $this->shop('620000001', 'Nim Store', 'nim-store');
        $this->store->recordSubscription(Plans::PRO, 1, 100000, 'orange_money');
        $this->actingAs($this->owner)->post('/admin/produits', ['name' => 'Robe', 'price' => '50 000', 'stock' => '10']);
    }

    /** @return array{0: User, 1: Store} */
    private function shop(string $phone, string $name, string $slug): array
    {
        $this->post('/deconnexion');
        $this->post('/inscription', ['name' => 'Patron '.$name, 'phone' => $phone, 'password' => 'motdepasse', 'password_confirmation' => 'motdepasse']);
        $this->post('/admin/boutique/creer', ['name' => $name, 'slug' => $slug, 'whatsapp_number' => $phone, 'city' => 'Conakry']);

        return [User::where('phone', '224'.$phone)->first(), Store::where('slug', $slug)->first()];
    }

    private function invite(array $data = []): string
    {
        $url = $this->actingAs($this->owner)->post('/admin/employes', $data + ['name' => 'Aïssatou', 'phone' => '621 00 00 02'])
            ->assertSessionHasNoErrors()->getSession()->get('staff_link')['url'];
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertStringContainsString('224621000002', $url);
        $this->assertMatchesRegularExpression('#/rejoindre/[A-Za-z0-9]{48}#', $query['text']);
        preg_match('#/rejoindre/[A-Za-z0-9]{48}#', $query['text'], $m);

        return $m[0];
    }

    private function employee(array $data = []): User
    {
        $link = $this->invite($data);
        $this->post('/deconnexion');
        $this->post($link, ['name' => 'Aïssatou', 'password' => 'monsecret', 'password_confirmation' => 'monsecret'])->assertRedirect('/admin');

        return User::where('phone', '224621000002')->first();
    }

    private function order(array $data = []): Order
    {
        $this->actingAs($this->owner)->post('/admin/commandes', $data + [
            'name' => 'Mariama', 'phone' => '622000003', 'address' => 'Kipé', 'status' => 'pending',
            'delivery_method_id' => $this->store->deliveryMethods()->first()->id, 'payment_method_id' => $this->store->paymentMethods()->first()->id,
            'items' => [['variant_id' => $this->store->products()->first()->variants()->first()->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();

        return $this->store->orders()->latest('id')->first();
    }

    public function test_an_invited_employee_chooses_a_password_and_works_on_the_shop(): void
    {
        $link = $this->invite();
        $this->assertDatabaseMissing('store_members', ['invite_hash' => basename($link)]); // l'empreinte seulement
        $this->post('/deconnexion');
        $this->get($link)->assertOk()->assertSee('Travaillez avec Nim Store')->assertSee('Aïssatou');
        $this->get($link)->assertOk(); // l'aperçu de WhatsApp n'use pas le lien
        $this->post($link, ['name' => 'Aïssatou', 'password' => 'court', 'password_confirmation' => 'court'])->assertSessionHasErrors('password');
        $this->post($link, ['name' => 'Aïssatou Bah', 'password' => 'monsecret', 'password_confirmation' => 'monsecret'])->assertRedirect('/admin');

        $employee = User::where('phone', '224621000002')->firstOrFail();
        $this->assertAuthenticatedAs($employee);
        $this->assertSame($this->store->id, $employee->membership->store_id);
        $this->get('/admin')->assertOk()->assertSee('À faire maintenant')->assertDontSee('Vos ventes')->assertDontSee('Bien démarrer')->assertSee('Compte');
        $this->get('/admin/boutique/creer')->assertRedirect('/admin');
        $this->get('/admin/moi')->assertOk()->assertSee('Nim Store');

        // Le lien ne sert qu'une fois, puis l'employé se connecte avec son numéro.
        $this->post('/deconnexion');
        $this->get($link)->assertSee('Ce lien ne marche plus');
        $this->post('/connexion', ['phone' => '621000002', 'password' => 'monsecret'])->assertRedirect('/admin');
        $this->actingAs($this->owner)->get('/admin/employes')->assertSee('Aïssatou Bah')->assertSee('Actif');
    }

    /** Toute page du patron qui n'est pas dans la liste est refusée, y compris celles qu'on ajoutera plus tard. */
    public function test_every_owner_page_is_closed_to_an_employee_by_default(): void
    {
        $order = $this->order();
        $employee = $this->employee();
        $member = $employee->membership;
        $outside = ['admin.store.create', 'admin.store.store', 'admin.account.destroy'];
        $names = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'admin.') || in_array($name, $outside, true)) {
                continue;
            }
            $names[] = substr($name, 6);
            $this->assertContains('store', $route->gatherMiddleware(), $name);
            if ($member->allows($name) || $name === 'admin.products.edit') {
                continue;
            }
            $url = preg_replace('/\{[^}]+\}/', (string) $order->id, str_replace(['{type}', '{token}'], ['orange_money', str_repeat('a', 24)], $route->uri()));
            $this->actingAs($employee)->call($route->methods()[0], $url)->assertForbidden();
        }

        // Pas de nom de page mal écrit dans la liste, et les pages sensibles n'y sont pas.
        $this->assertSame([], array_diff([...StoreMember::ROUTES, ...StoreMember::PRODUCT_ROUTES], $names));
        foreach (['orders.export', 'customers.index', 'settings.store', 'payments.mobile', 'subscription', 'staff.index', 'staff.store', 'promos.index', 'reviews.reply'] as $closed) {
            $this->assertContains($closed, $names);
            $this->assertFalse($member->allows('admin.'.$closed), $closed);
        }
        $member->can_edit_products = true;
        $this->assertFalse($member->allows('admin.payments.mobile'));
        $this->get('/admin/reglages')->assertForbidden()->assertSee('réservée au patron');
    }

    public function test_an_employee_page_never_links_to_a_closed_page(): void
    {
        $order = $this->order();
        $employee = $this->employee();
        $admin = collect(Route::getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'admin.'));
        // « /admin/produits » est ouvert en lecture mais fermé en écriture : on ne cherche que les adresses entièrement fermées.
        $open = $admin->filter(fn ($r) => $employee->membership->allows($r->getName()) || $r->getName() === 'admin.products.edit')->map(fn ($r) => $r->uri());
        $closed = $admin->map(fn ($r) => $r->uri())->unique()->diff($open)
            ->map(fn ($uri) => '#(href|action)="'.preg_quote(url($uri), '#').'[?"]#')
            ->map(fn ($pattern) => preg_replace('/(%7B|\\\\\{).+?(%7D|\\\\\})/', '\d+', $pattern));
        $this->assertGreaterThan(25, $closed->count());
        // Le contrôle sait reconnaître ces liens : la même commande vue par le patron en contient.
        $ownerPage = $this->actingAs($this->owner)->get('/admin/commandes/'.$order->id)->getContent();
        $this->assertTrue($closed->contains(fn ($p) => str_contains($p, 'clients') && preg_match($p, $ownerPage)));
        $product = $this->store->products()->first();

        foreach (['/admin', '/admin/commandes', '/admin/commandes/nouvelle', '/admin/commandes/'.$order->id, '/admin/produits', '/admin/produits/'.$product->id.'/stock', '/admin/moi', '/admin/partager'] as $page) {
            $html = $this->actingAs($employee)->get($page)->assertOk()->getContent();
            foreach ($closed as $pattern) {
                // Le formulaire du message d'accueil reste affiché, sans bouton « Enregistrer ».
                if ($page === '/admin/partager' && str_contains($pattern, 'message')) {
                    continue;
                }
                $this->assertDoesNotMatchRegularExpression($pattern, $html, $page);
            }
        }
        // Les SMS Orange Money arrivent chez le patron, pas chez l'employé.
        $order->paymentProofs()->create(['path' => 'x.jpg', 'reference' => 'PP1', 'store_id' => $this->store->id]);
        $order->forceFill(['payment_method_type' => 'orange_money'])->save();
        $this->get('/admin/commandes/'.$order->id)->assertSee('donnez le n° de transaction au patron')->assertDontSee('dans vos SMS')->assertDontSee('Vérifiez sur votre téléphone');
        $this->get('/admin/partager')->assertDontSee('Ce qui fait vendre')->assertDontSee('>Enregistrer<', false);
    }

    public function test_an_employee_handles_orders_and_the_owner_sees_who_did_what(): void
    {
        $order = $this->order();
        $employee = $this->employee();

        $this->actingAs($employee)->patch("/admin/commandes/{$order->id}/statuts", ['status' => 'confirmed', 'payment_status' => 'paid', 'fulfillment_status' => 'unfulfilled'])->assertSessionHasNoErrors();
        $this->post('/admin/commandes/actions', ['action' => 'fulfilled', 'orders' => [$order->id]])->assertSessionHasNoErrors();
        $this->post("/admin/commandes/{$order->id}/annuler")->assertSessionHasNoErrors();
        $this->post("/admin/commandes/{$order->id}/annuler"); // déjà annulée : rien de plus dans l'historique

        $events = $order->events()->reorder('id')->get();
        $this->assertSame(['Commande saisie à la main', 'Commande : En attente → Confirmée · Paiement : Non payée → Payée', 'Livraison : Livrée', 'Commande annulée, stock remis'], $events->pluck('action')->all());
        $this->assertSame([$this->owner->name, 'Aïssatou', 'Aïssatou', 'Aïssatou'], $events->pluck('author')->all());
        $this->get("/admin/commandes/{$order->id}")->assertOk()->assertDontSee('Historique');
        $this->actingAs($this->owner)->get("/admin/commandes/{$order->id}")->assertSee('Historique (4)')->assertSee('Non payée → Payée');
    }

    public function test_price_and_product_changes_need_the_owner_permission(): void
    {
        $employee = $this->employee();
        $product = $this->store->products()->first();
        $variant = $product->variants()->first();
        $sale = fn () => ['name' => 'Fatou', 'phone' => '622000004', 'status' => 'completed', 'paid' => 1,
            'delivery_method_id' => $this->store->deliveryMethods()->first()->id, 'payment_method_id' => $this->store->paymentMethods()->first()->id,
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'price' => '1 000']]];

        // Sans le droit : prix du catalogue, fiche fermée (on arrive sur le stock).
        $this->actingAs($employee)->get('/admin/commandes/nouvelle')->assertSee('Prix du catalogue');
        $this->post('/admin/commandes', $sale())->assertSessionHasNoErrors();
        $this->assertSame(50000, $this->store->orders()->latest('id')->first()->subtotal);
        $this->get("/admin/produits/{$product->id}")->assertRedirect("/admin/produits/{$product->id}/stock");
        $this->put("/admin/produits/{$product->id}", ['name' => 'Robe', 'price' => '10'])->assertForbidden();
        $this->get('/admin/produits/creer')->assertForbidden();

        // Avec le droit : prix négocié et fiche ouverte.
        $this->actingAs($this->owner)->put('/admin/employes/'.$employee->membership->id, ['can_edit_products' => 1])->assertRedirect('/admin/employes');
        $this->actingAs($employee)->get("/admin/produits/{$product->id}")->assertOk();
        $this->get('/admin/categories')->assertOk();
        $this->post('/admin/commandes', $sale());
        $this->assertSame(1000, $this->store->orders()->latest('id')->first()->subtotal);
    }

    public function test_stock_correction_keeps_sales_made_meanwhile_and_names_the_author(): void
    {
        $employee = $this->employee();
        $product = $this->store->products()->first();
        $variant = $product->variants()->first();
        $this->actingAs($employee)->get("/admin/produits/{$product->id}/stock")->assertOk()->assertSee('value="10"', false);

        $variant->update(['stock' => 8]); // 2 ventes pendant la saisie
        $this->put("/admin/produits/{$product->id}/stock", ['stock' => [$variant->id => 15], 'before' => [$variant->id => 10]])->assertSessionHasNoErrors();
        $this->assertSame(13, $variant->fresh()->stock);
        $movement = StockMovement::latest('id')->first();
        $this->assertSame([5, 'adjust', 'Aïssatou'], [$movement->delta, $movement->reason, $movement->author]);

        $this->put("/admin/produits/{$product->id}/stock", ['stock' => [$variant->id => -1], 'before' => [$variant->id => 13]])->assertSessionHasErrors();
        $this->put("/admin/produits/{$product->id}/stock", ['stock' => [$variant->id => 0], 'before' => [$variant->id => 20]]);
        $this->assertSame(0, $variant->fresh()->stock); // jamais négatif
        $this->actingAs($this->owner)->get("/admin/produits/{$product->id}/stock")->assertSee('Aïssatou')->assertSee('Derniers changements');
    }

    public function test_an_employee_never_reaches_another_shop(): void
    {
        [$other, $otherStore] = $this->shop('620000009', 'Autre', 'autre-boutique');
        $this->actingAs($other)->post('/admin/produits', ['name' => 'Sac', 'price' => '1000', 'stock' => '3']);
        $foreign = $otherStore->products()->first();
        $employee = $this->employee();

        $this->actingAs($employee)->get("/admin/produits/{$foreign->id}/stock")->assertNotFound();
        $this->put("/admin/produits/{$foreign->id}/stock", ['stock' => [1 => 1], 'before' => [1 => 0]])->assertNotFound();
        // Un autre patron ne peut ni retirer ni modifier cet employé.
        $id = $employee->membership->id;
        $this->actingAs($other)->delete("/admin/employes/{$id}")->assertNotFound();
        $this->actingAs($other)->post("/admin/employes/{$id}/lien")->assertForbidden(); // pas de formule Pro
        $this->assertDatabaseHas('store_members', ['id' => $id, 'user_id' => $employee->id]);
    }

    public function test_an_invitation_never_takes_over_an_existing_account(): void
    {
        $existing = User::create(['name' => 'Aïssatou', 'phone' => '224621000002', 'password' => 'ancien-secret']);
        $link = $this->invite();
        $this->post('/deconnexion');
        $this->get($link)->assertSee('a déjà un compte Wanllan')->assertDontSee('Confirmez le mot de passe');
        $this->post($link, ['name' => 'X', 'password' => 'nouveau-secret', 'password_confirmation' => 'nouveau-secret'])->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->assertTrue(Hash::check('ancien-secret', $existing->fresh()->password));

        $this->post($link, ['password' => 'ancien-secret'])->assertRedirect('/admin');
        $member = $existing->membership()->first();
        $this->assertFalse($member->created_account);

        // Le patron ne peut pas refaire le mot de passe de ce compte, et le retrait ne le supprime pas.
        $this->actingAs($this->owner)->post("/admin/employes/{$member->id}/lien")->assertSessionHasErrors('staff');
        $this->assertNull($existing->fresh()->password_reset_hash);
        $this->delete("/admin/employes/{$member->id}");
        $this->assertModelExists($existing);
        $this->assertModelMissing($member);
    }

    public function test_invitation_limits(): void
    {
        $post = fn (string $phone) => $this->actingAs($this->owner)->post('/admin/employes', ['name' => 'Test', 'phone' => $phone]);
        $post('620000001')->assertSessionHasErrors('phone'); // son propre numéro
        $post('123')->assertSessionHasErrors('phone');
        $this->shop('620000009', 'Autre', 'autre-boutique');
        $post('620000009')->assertSessionHasErrors('phone'); // a déjà sa boutique
        for ($i = 1; $i <= 5; $i++) {
            $post('62300000'.$i)->assertSessionHasNoErrors();
        }
        $post('623000001')->assertSessionHasErrors('phone'); // déjà dans la liste
        $post('623000006')->assertSessionHasErrors('phone'); // 5 au plus
        $this->assertSame(5, $this->store->members()->count());

        // Le patron qui essaie le lien sur son téléphone garde sa session et ne l'use pas.
        $member = $this->store->members()->first();
        $path = parse_url($member->createInviteUrl(), PHP_URL_PATH);
        $this->get($path)->assertSee('Ce lien est pour');
        $this->post($path, ['name' => 'X', 'password' => 'monsecret', 'password_confirmation' => 'monsecret'])->assertRedirect($path);
        $this->assertFalse($member->fresh()->hasJoined());
        $this->travel(StoreMember::INVITE_DAYS + 1)->days();
        $this->post('/deconnexion');
        $this->get($path)->assertSee('Ce lien ne marche plus');
    }

    public function test_removal_is_immediate_and_deletes_the_account_created_for_the_job(): void
    {
        $order = $this->order();
        $employee = $this->employee();
        $this->actingAs($employee)->patch("/admin/commandes/{$order->id}/statuts", ['status' => 'confirmed', 'payment_status' => 'unpaid', 'fulfillment_status' => 'unfulfilled']);
        PushSubscription::create(['user_id' => $employee->id, 'endpoint' => 'https://fcm.googleapis.com/a', 'endpoint_hash' => hash('sha256', 'a'), 'public_key' => 'k', 'auth_token' => 't', 'device' => 'Android']);
        $this->assertSame([$this->owner->id, $employee->id], $this->store->fresh()->alertUserIds());

        $this->actingAs($this->owner)->delete('/admin/employes/'.$employee->membership->id)->assertRedirect('/admin/employes');
        $this->assertModelMissing($employee);
        $this->assertDatabaseCount('push_subscriptions', 0);
        $this->assertSame([$this->owner->id], $this->store->fresh()->alertUserIds());
        $this->get("/admin/commandes/{$order->id}")->assertSee('Aïssatou'); // l'historique garde le nom
        $this->post('/deconnexion');
        $this->post('/connexion', ['phone' => '621000002', 'password' => 'monsecret'])->assertSessionHasErrors('phone');
    }

    public function test_an_employee_can_leave_and_a_forgotten_password_goes_through_the_owner(): void
    {
        $employee = $this->employee();
        $url = $this->actingAs($this->owner)->post('/admin/employes/'.$employee->membership->id.'/lien')->getSession()->get('staff_link')['url'];
        $this->assertStringContainsString('224621000002', $url);
        $this->assertNotNull($employee->fresh()->password_reset_hash);
        $this->actingAs($employee)->get('/admin')->assertOk();

        $this->post('/admin/moi/partir')->assertRedirect('/connexion');
        $this->assertGuest();
        $this->assertModelMissing($employee);
        $this->assertDatabaseCount('store_members', 0);
        $this->actingAs($this->owner)->post('/admin/moi/partir')->assertNotFound();
        $this->get('/admin/moi')->assertRedirect('/admin/reglages');
        $this->assertModelExists($this->store);
    }

    public function test_access_pauses_when_the_pro_plan_ends_and_comes_back_with_it(): void
    {
        $employee = $this->employee();
        $pending = $this->store->members()->create(['name' => 'Boubacar', 'phone' => '224623000001']);
        $path = parse_url($pending->createInviteUrl(), PHP_URL_PATH);
        $this->store->forceFill(['plan_expires_at' => now()->subDay()])->save();

        $this->actingAs($employee)->get('/admin/commandes')->assertForbidden()->assertSee('en pause');
        $this->assertSame([$this->owner->id], $this->store->fresh()->alertUserIds());
        $this->post('/deconnexion');
        $this->get($path)->assertSee('Ce lien ne marche plus');
        $this->actingAs($this->owner)->get('/admin/employes')->assertOk()->assertSee('En pause')->assertSee('Voir les formules');
        $this->post('/admin/employes', ['name' => 'Autre', 'phone' => '623000002'])->assertForbidden();

        $this->store->fresh()->recordSubscription(Plans::PRO, 1, 100000, 'orange_money');
        $this->actingAs($employee)->get('/admin/commandes')->assertOk();
    }

    public function test_suspended_shop_closed_account_and_storefront(): void
    {
        $employee = $this->employee();
        $this->actingAs($employee)->get('/nim-store')->assertOk()->assertSee('Retour à mon espace');
        $order = $this->order(['status' => 'completed']);
        $order->forceFill(['source' => 'direct'])->save();
        $this->actingAs($employee);
        $this->assertFalse($order->fresh()->canBeReviewed()); // pas d'avis écrit par la maison

        $this->store->suspend('Test');
        $this->get('/admin')->assertForbidden()->assertSee('Prévenez votre patron')->assertDontSee('Écrire au support');
        $this->store->reactivate();

        // Le patron ferme son compte : les comptes de ses employés partent avec.
        $this->actingAs($this->owner->fresh())->delete('/admin/compte', ['password' => 'motdepasse'])->assertRedirect('/');
        $this->assertModelMissing($employee);
        $this->assertModelMissing($this->store);
    }

    public function test_free_plan_sees_the_offer_but_cannot_invite(): void
    {
        [$other] = $this->shop('620000009', 'Autre', 'autre-boutique');
        $this->actingAs($other)->get('/admin/employes')->assertOk()->assertSee('Compris dans la formule Pro')->assertDontSee('Préparer l');
        $this->post('/admin/employes', ['name' => 'Test', 'phone' => '623000001'])->assertForbidden();
        $this->assertContains('rejoindre', Store::RESERVED_SLUGS);
    }
}
