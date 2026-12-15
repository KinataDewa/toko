<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DebtPayment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SuperAdminHardDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function createProductWithStock(float $stok = 10, float $hargaBeli = 10000, float $hargaJual = 15000): array
    {
        $product = Product::create([
            'nama' => 'Beras Test',
            'kategori' => 'sembako',
            'satuan_dasar' => 'kg',
            'boleh_desimal' => false,
            'stok' => $stok,
            'stok_minimum' => 2,
            'harga_beli' => $hargaBeli,
            'aktif' => true,
        ]);

        $unit = $product->units()->create([
            'nama' => 'kg',
            'isi' => 1,
        ]);

        $unit->prices()->create([
            'min_qty' => 1,
            'harga' => $hargaJual,
        ]);

        $lot = StockLot::create([
            'product_id' => $product->id,
            'harga_beli' => $hargaBeli,
            'qty_awal' => $stok,
            'qty_sisa' => $stok,
        ]);

        return [$product, $unit, $lot];
    }

    private function createSaleThroughKasir(User $actor, Product $product, int $unitId, float $qty = 3, string $metode = 'tunai', ?int $customerId = null, float $bayar = 100000): Sale
    {
        $payload = [
            'metode_bayar' => $metode,
            'bayar' => $bayar,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unitId,
                    'jumlah' => $qty,
                    'grosir' => false,
                ],
            ],
        ];

        if ($customerId !== null) {
            $payload['customer_id'] = $customerId;
        }

        $this->actingAs($actor)->post(route('sales.store'), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        return Sale::latest('id')->firstOrFail();
    }

    public function test_super_admin_can_hard_delete_completed_sale_without_restoring_stock_or_lots(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        [$product, $unit, $lot] = $this->createProductWithStock(stok: 10);

        $sale = $this->createSaleThroughKasir($superAdmin, $product, $unit->id, qty: 3);

        $this->assertEquals(7.0, (float) $product->fresh()->stok);
        $this->assertEquals(7.0, (float) $lot->fresh()->qty_sisa);
        $this->assertDatabaseHas('stock_movements', ['catatan' => $sale->invoice]);

        $response = $this->actingAs($superAdmin)
            ->from(route('sales.index'))
            ->delete(route('sales.destroy', $sale));

        $response->assertRedirect(route('sales.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('sales', ['id' => $sale->id]);
        $this->assertDatabaseMissing('sale_items', ['sale_id' => $sale->id]);
        $this->assertDatabaseMissing('stock_movements', ['catatan' => $sale->invoice]);
        $this->assertEquals(7.0, (float) $product->fresh()->stok);
        $this->assertEquals(7.0, (float) $lot->fresh()->qty_sisa);
    }

    public function test_super_admin_hard_deleting_already_cancelled_sale_does_not_double_restore_stock(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        [$product, $unit, $lot] = $this->createProductWithStock(stok: 10);

        $sale = $this->createSaleThroughKasir($superAdmin, $product, $unit->id, qty: 4);

        $this->actingAs($superAdmin)
            ->post(route('sales.cancel', $sale), ['catatan' => 'Salah input'])
            ->assertRedirect();

        $this->assertEquals(10.0, (float) $product->fresh()->stok);
        $this->assertEquals(10.0, (float) $lot->fresh()->qty_sisa);

        $this->actingAs($superAdmin)
            ->delete(route('sales.destroy', $sale))
            ->assertRedirect();

        $this->assertDatabaseMissing('sales', ['id' => $sale->id]);
        $this->assertSame(0, StockMovement::whereIn('catatan', [$sale->invoice, 'Batal ' . $sale->invoice])->count());
        $this->assertEquals(10.0, (float) $product->fresh()->stok);
        $this->assertEquals(10.0, (float) $lot->fresh()->qty_sisa);
    }

    public function test_super_admin_cannot_hard_delete_kasbon_sale_with_active_installment(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        [$product, $unit] = $this->createProductWithStock(stok: 10);
        $customer = Customer::create(['nama' => 'Budi', 'aktif' => true]);

        $sale = $this->createSaleThroughKasir($superAdmin, $product, $unit->id, qty: 2, metode: 'kasbon', customerId: $customer->id, bayar: 0);

        $payment = DebtPayment::create([
            'customer_id' => $customer->id,
            'user_id' => $superAdmin->id,
            'jumlah' => 10000,
            'metode' => 'tunai',
            'status' => 'selesai',
        ]);
        DB::table('debt_payment_sales')->insert([
            'debt_payment_id' => $payment->id,
            'sale_id' => $sale->id,
            'jumlah' => 10000,
        ]);

        $this->actingAs($superAdmin)
            ->from(route('sales.index'))
            ->delete(route('sales.destroy', $sale))
            ->assertSessionHasErrors('sale');

        $this->assertDatabaseHas('sales', ['id' => $sale->id]);
    }

    public function test_owner_and_kasir_cannot_hard_delete_transactions(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_OWNER]);
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);
        [$product, $unit] = $this->createProductWithStock(stok: 10);

        $sale = $this->createSaleThroughKasir($kasir, $product, $unit->id, qty: 1);

        $this->actingAs($owner)
            ->delete(route('sales.destroy', $sale))
            ->assertNotFound();

        $this->actingAs($kasir)
            ->delete(route('sales.destroy', $sale))
            ->assertNotFound();

        $this->assertDatabaseHas('sales', ['id' => $sale->id]);
    }

    public function test_super_admin_can_access_owner_routes_and_only_super_admin_can_manage_super_admins(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $owner = User::factory()->create(['role' => User::ROLE_OWNER]);
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        // Super admin can access owner routes
        $this->actingAs($superAdmin)->get(route('reports.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('users.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('stock.index'))->assertOk();

        // Kasir is blocked from owner routes
        $this->actingAs($kasir)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($kasir)->get(route('users.index'))->assertForbidden();

        // Owner cannot see super_admin accounts or mentions in /pengguna
        $this->actingAs($owner)->get(route('users.index'))
            ->assertOk()
            ->assertDontSee($superAdmin->email)
            ->assertDontSee('Super Admin')
            ->assertDontSee('super admin');

        // Owner cannot create, edit, or toggle a super_admin (returns 404 to keep role hidden)
        $this->actingAs($owner)->post(route('users.store'), [
            'name' => 'Escalate',
            'email' => 'escalate@toko.test',
            'role' => User::ROLE_SUPER_ADMIN,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('role');

        $this->actingAs($owner)->get(route('users.edit', $superAdmin))->assertNotFound();
        $this->actingAs($owner)->put(route('users.update', $superAdmin), [
            'name' => 'Hacked',
            'email' => $superAdmin->email,
            'role' => User::ROLE_KASIR,
        ])->assertNotFound();
        $this->actingAs($owner)->patch(route('users.toggle', $superAdmin))->assertNotFound();

        // Super admin can create another super_admin
        $this->actingAs($superAdmin)->post(route('users.store'), [
            'name' => 'Second Super Admin',
            'email' => 'sa2@toko.test',
            'role' => User::ROLE_SUPER_ADMIN,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'sa2@toko.test',
            'role' => User::ROLE_SUPER_ADMIN,
        ]);
    }

    public function test_super_admin_can_edit_completed_sale_and_recalculates_stock_lots_and_totals(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        [$product, $unit, $lot] = $this->createProductWithStock(stok: 10, hargaBeli: 10000, hargaJual: 15000);

        $sale = $this->createSaleThroughKasir($superAdmin, $product, $unit->id, qty: 3);
        $this->assertEquals(7.0, (float) $product->fresh()->stok);
        $this->assertEquals(7.0, (float) $lot->fresh()->qty_sisa);

        $this->actingAs($superAdmin)->get(route('sales.edit', $sale))->assertOk();

        $response = $this->actingAs($superAdmin)->put(route('sales.update', $sale), [
            'created_at' => '2026-12-10 14:30',
            'metode_bayar' => 'qris',
            'bayar' => 0,
            'catatan' => 'Koreksi jumlah & metode',
            'items' => [
                [
                    'product_id' => $product->id,
                    'satuan' => 'kg',
                    'isi' => 1,
                    'jumlah' => 5,
                    'harga' => 16000,
                    'grosir' => false,
                ],
            ],
        ]);

        $response->assertRedirect(route('sales.index', ['dari' => '2026-12-10', 'sampai' => '2026-12-10']))
            ->assertSessionHas('status');

        $sale->refresh();
        $this->assertSame('qris', $sale->metode_bayar);
        $this->assertEquals(80000.0, (float) $sale->total);
        $this->assertEquals(80000.0, (float) $sale->bayar);
        $this->assertEquals(0.0, (float) $sale->kembalian);
        $this->assertSame('Koreksi jumlah & metode', $sale->catatan);
        $this->assertSame('2026-12-10 14:30', $sale->created_at->format('Y-m-d H:i'));

        // Stock & FIFO lot reflect new qty (10 - 5 = 5, not 7 - 5 = 2)
        $this->assertEquals(5.0, (float) $product->fresh()->stok);
        $this->assertEquals(5.0, (float) $lot->fresh()->qty_sisa);
        $this->assertSame(1, StockMovement::where('catatan', $sale->invoice)->where('tipe', 'keluar')->count());
        $this->assertEquals(-5.0, (float) StockMovement::where('catatan', $sale->invoice)->where('tipe', 'keluar')->value('qty'));
    }

    public function test_super_admin_editing_cancelled_sale_does_not_alter_stock(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        [$product, $unit, $lot] = $this->createProductWithStock(stok: 10);

        $sale = $this->createSaleThroughKasir($superAdmin, $product, $unit->id, qty: 2);
        $this->actingAs($superAdmin)->post(route('sales.cancel', $sale), ['catatan' => 'Batal awal'])->assertRedirect();

        $this->assertEquals(10.0, (float) $product->fresh()->stok);
        $this->assertEquals(10.0, (float) $lot->fresh()->qty_sisa);

        $this->actingAs($superAdmin)->put(route('sales.update', $sale), [
            'created_at' => $sale->created_at->format('Y-m-d H:i'),
            'metode_bayar' => 'transfer',
            'catatan' => 'Catatan diperbarui',
            'items' => [
                [
                    'product_id' => $product->id,
                    'satuan' => 'kg',
                    'isi' => 1,
                    'jumlah' => 4,
                    'harga' => 15000,
                    'grosir' => false,
                ],
            ],
        ])->assertRedirect();

        $sale->refresh();
        $this->assertSame('batal', $sale->status);
        $this->assertSame('Catatan diperbarui', $sale->catatan);
        $this->assertEquals(60000.0, (float) $sale->total);
        $this->assertEquals(10.0, (float) $product->fresh()->stok);
        $this->assertEquals(10.0, (float) $lot->fresh()->qty_sisa);
    }

    public function test_super_admin_cannot_edit_kasbon_sale_with_active_installment(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        [$product, $unit] = $this->createProductWithStock(stok: 10);
        $customer = Customer::create(['nama' => 'Siti', 'aktif' => true]);

        $sale = $this->createSaleThroughKasir($superAdmin, $product, $unit->id, qty: 2, metode: 'kasbon', customerId: $customer->id, bayar: 0);

        $payment = DebtPayment::create([
            'customer_id' => $customer->id,
            'user_id' => $superAdmin->id,
            'jumlah' => 10000,
            'metode' => 'tunai',
            'status' => 'selesai',
        ]);
        DB::table('debt_payment_sales')->insert([
            'debt_payment_id' => $payment->id,
            'sale_id' => $sale->id,
            'jumlah' => 10000,
        ]);

        $this->actingAs($superAdmin)
            ->from(route('sales.edit', $sale))
            ->put(route('sales.update', $sale), [
                'created_at' => $sale->created_at->format('Y-m-d H:i'),
                'metode_bayar' => 'kasbon',
                'customer_id' => $customer->id,
                'bayar' => 0,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'satuan' => 'kg',
                        'isi' => 1,
                        'jumlah' => 1,
                        'harga' => 15000,
                        'grosir' => false,
                    ],
                ],
            ])
            ->assertSessionHasErrors('sale');
    }

    public function test_owner_and_kasir_cannot_edit_transactions(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_OWNER]);
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);
        [$product, $unit] = $this->createProductWithStock(stok: 10);

        $sale = $this->createSaleThroughKasir($kasir, $product, $unit->id, qty: 1);

        $payload = [
            'created_at' => $sale->created_at->format('Y-m-d H:i'),
            'metode_bayar' => 'qris',
            'items' => [
                [
                    'product_id' => $product->id,
                    'satuan' => 'kg',
                    'isi' => 1,
                    'jumlah' => 1,
                    'harga' => 15000,
                ],
            ],
        ];

        $this->actingAs($owner)->get(route('sales.edit', $sale))->assertNotFound();
        $this->actingAs($owner)->put(route('sales.update', $sale), $payload)->assertNotFound();

        $this->actingAs($kasir)->get(route('sales.edit', $sale))->assertNotFound();
        $this->actingAs($kasir)->put(route('sales.update', $sale), $payload)->assertNotFound();
    }

    public function test_super_admin_can_hard_delete_stock_movement_log_without_changing_stock_or_lots(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $owner = User::factory()->create(['role' => User::ROLE_OWNER]);
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);
        [$product, $unit] = $this->createProductWithStock(stok: 10);

        $this->actingAs($superAdmin)->post(route('stock.store'), [
            'catatan' => 'Supplier A',
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit_id' => $unit->id,
                    'jumlah' => 5,
                    'harga_beli' => 10000,
                ],
            ],
        ])->assertRedirect(route('stock.index'));

        $movement = StockMovement::where('tipe', 'masuk')->latest('id')->firstOrFail();
        $lot = StockLot::where('stock_movement_id', $movement->id)->firstOrFail();

        $this->assertEquals(15.0, (float) $product->fresh()->stok);
        $this->assertEquals(5.0, (float) $lot->fresh()->qty_sisa);

        // Owner and kasir get 404 (hidden) and owner does not see the delete endpoint in /stok
        $this->actingAs($owner)->get(route('stock.index'))
            ->assertOk()
            ->assertDontSee(route('stock.movements.destroy', $movement));
        $this->actingAs($owner)->delete(route('stock.movements.destroy', $movement))->assertNotFound();
        $this->actingAs($kasir)->delete(route('stock.movements.destroy', $movement))->assertNotFound();

        // Super admin deletes the stock log without modifying stock or active lots
        $this->actingAs($superAdmin)
            ->from(route('stock.index'))
            ->delete(route('stock.movements.destroy', $movement))
            ->assertRedirect(route('stock.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('stock_movements', ['id' => $movement->id]);
        $this->assertNull($lot->fresh()->stock_movement_id);
        $this->assertEquals(15.0, (float) $product->fresh()->stok);
        $this->assertEquals(5.0, (float) $lot->fresh()->qty_sisa);
    }
}
