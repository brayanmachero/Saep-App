<?php

namespace Tests\Feature;

use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\VerificarConsentimientoDatos;
use App\Models\PreventionCategory;
use App\Models\PreventionMedia;
use App\Models\PreventionPost;
use App\Models\User;
use App\Support\PreventionPortalAccess;
use App\Support\PreventionPostBody;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PreventionPortalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email');
            $t->boolean('activo')->default(true);
            $t->unsignedBigInteger('rol_id')->nullable();
            $t->string('apellido_paterno')->nullable();
            $t->string('apellido_materno')->nullable();
            $t->string('foto_perfil')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        (require database_path('migrations/2026_12_10_140000_create_prevention_publications.php'))->up();
        (require database_path('migrations/2026_12_10_200000_add_rich_body_to_prevention_posts.php'))->up();
        Storage::fake('local');
        $this->withoutMiddleware([ForcePasswordChange::class, VerificarConsentimientoDatos::class]);
        $this->travelTo(now()->setTimezone('America/Santiago')->setDate(2026, 12, 10)->setTime(11, 0));
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function oscar(): User
    {
        $u = User::create(['name' => 'Oscar', 'email' => 'ogamarra@saep.cl', 'activo' => true]);
        $this->actingAs($u);

        return $u;
    }

    private function publication(array $extra = []): PreventionPost
    {
        return PreventionPost::create($extra + ['slug' => Str::slug($extra['title'] ?? 'publicacion').'-'.Str::random(8), 'title' => 'Publicación de prueba', 'body' => 'Contenido de Prevención SAEP', 'category_id' => PreventionCategory::first()->id, 'kind' => 'news', 'status' => 'published', 'published_at' => now(), 'created_by' => 1, 'updated_by' => 1, 'version' => 1]);
    }

    private function pdf(PreventionPost $post): PreventionMedia
    {
        $path = 'prevention-publications/'.$post->id.'/test.pdf';
        Storage::disk('local')->put($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF");

        return PreventionMedia::create(['post_id' => $post->id, 'path' => $path, 'name' => 'Material preventivo.pdf', 'mime' => 'application/pdf', 'kind' => 'pdf', 'size' => 70]);
    }

    private function data(array $extra = []): array
    {
        return $extra + ['title' => 'Novedad del equipo', 'body' => 'Un mensaje para la comunidad.', 'kind' => 'news', 'category_id' => PreventionCategory::first()->id, 'intent' => 'draft'];
    }

    public function test_public_feed_and_library_only_expose_currently_published_content(): void
    {
        $pub = $this->publication(['title' => 'Visible para la comunidad']);
        $this->pdf($pub);
        $draft = $this->publication(['title' => 'Borrador reservado', 'status' => 'draft']);
        $this->pdf($draft);
        $this->publication(['title' => 'Archivo retirado', 'status' => 'archived']);
        $this->publication(['title' => 'Publicación futura', 'published_at' => now()->addDay()]);
        $this->get('/prevencion')->assertOk()->assertSee('Visible para la comunidad')->assertDontSee('Borrador reservado')->assertDontSee('Archivo retirado')->assertDontSee('Publicación futura')->assertCookie('prevention_visitor');
        $this->get('/prevencion?vista=biblioteca')->assertOk()->assertViewHas('resources', fn ($r) => $r->total() === 1);
        $this->get(route('prevention.public.show', $draft))->assertNotFound();
    }

    public function test_empty_library_renders_an_informative_card_without_template_source(): void
    {
        $this->get('/prevencion?vista=biblioteca')->assertOk()
            ->assertSee('La biblioteca aún no tiene recursos')
            ->assertSee('class="pvp-card pvp-empty"', false)
            ->assertDontSee('@include', false);
    }

    public function test_library_with_no_filter_matches_renders_the_empty_card(): void
    {
        $this->pdf($this->publication(['title' => 'Material disponible']));
        $this->get('/prevencion?vista=biblioteca&tipo=video')->assertOk()
            ->assertViewHas('resources', fn ($r) => $r->total() === 0)
            ->assertSee('No encontramos recursos con estos filtros')
            ->assertSee('class="pvp-card pvp-empty"', false)
            ->assertDontSee('@include', false);
    }

    public function test_public_documents_are_inline_and_private_draft_or_archived_files_cannot_be_fetched(): void
    {
        $post = $this->publication(['status' => 'draft']);
        $file = $this->pdf($post);
        $this->get(route('prevention.public.media', $file))->assertNotFound();
        $post->update(['status' => 'published']);
        $response = $this->get(route('prevention.public.media', $file))->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline;', $response->headers->get('Content-Disposition'));
        $this->get(route('prevention.public.show', $post))->assertOk()->assertSee('data-pdf-url', false)->assertSee('Pantalla completa')->assertDontSee('Descargar');
        $post->update(['status' => 'archived']);
        $this->get(route('prevention.public.media', $file))->assertNotFound();
    }

    public function test_search_category_and_format_filters_do_not_leak_other_posts(): void
    {
        $category = PreventionCategory::where('slug', 'protocolos')->first();
        $post = $this->publication(['title' => 'Guía de nuestro equipo', 'category_id' => $category->id]);
        $this->pdf($post);
        $this->publication(['title' => 'Novedad diferente']);
        $this->get('/prevencion?categoria=protocolos&tipo=document&q=Gu%C3%ADa')->assertOk()->assertSee('Guía de nuestro equipo')->assertDontSee('Novedad diferente');
        $this->get('/prevencion?tipo=video')->assertOk()->assertViewHas('posts', fn ($p) => $p->total() === 0);
    }

    public function test_like_is_idempotent_for_one_browser_and_can_be_removed(): void
    {
        $post = $this->publication();
        $this->withCredentials()->withCookie('prevention_visitor', (string) Str::uuid());
        foreach (range(1, 2) as $attempt) {
            $this->putJson(route('prevention.public.like', $post), ['liked' => true])->assertOk()->assertJson(['count' => 1, 'liked' => true]);
        }
        $this->assertDatabaseCount('prevention_likes', 1);
        $this->get('/prevencion')->assertOk()->assertSee('Te gusta');
        $this->putJson(route('prevention.public.like', $post), ['liked' => false])->assertOk()->assertJson(['count' => 0]);
    }

    public function test_drafts_cannot_receive_likes_and_like_requests_keep_csrf_protection(): void
    {
        $draft = $this->publication(['status' => 'draft']);
        $this->putJson(route('prevention.public.like', $draft), ['liked' => true])->assertNotFound();
        $pub = $this->publication();
        $this->app->instance('env', 'production');
        $this->putJson(route('prevention.public.like', $pub), ['liked' => true])->assertStatus(419);
        $this->assertDatabaseCount('prevention_likes', 0);
    }

    public function test_oscar_can_prepare_preview_publish_and_archive_with_media(): void
    {
        $this->oscar();
        $pdf = UploadedFile::fake()->createWithContent('material.pdf', "%PDF-1.4\nMaterial preventivo\n%%EOF");
        $this->post(route('prevention.admin.store'), $this->data(['files' => [$pdf]]))->assertRedirect();
        $post = PreventionPost::firstOrFail();
        $this->assertSame('draft', $post->status);
        $this->assertSame(1, $post->media()->count());
        Storage::disk('local')->assertExists($post->media->first()->path);
        $this->get(route('prevention.admin.preview', $post))->assertOk()->assertSee('Vista previa privada')->assertSee('data-pdf-url', false);
        $this->put(route('prevention.admin.update', $post), $this->data(['intent' => 'publish', 'version' => $post->version]))->assertRedirect();
        $post->refresh();
        $this->assertTrue($post->isPublic());
        $this->post(route('prevention.admin.archive', $post))->assertRedirect();
        $post->refresh();
        $this->assertSame('archived', $post->status);
        $this->assertSame(3, $post->events()->count());
        $this->get(route('prevention.admin.index'))->assertOk()->assertSee('Archivada');
    }

    public function test_management_is_not_granted_to_another_user_just_by_being_active(): void
    {
        $other = User::create(['name' => 'Otro', 'email' => 'otro@saep.cl', 'activo' => true]);
        $this->actingAs($other);
        $post = $this->publication(['status' => 'draft']);
        $file = $this->pdf($post);
        $this->get(route('prevention.admin.index'))->assertForbidden();
        $this->get(route('prevention.admin.preview', $post))->assertForbidden();
        $this->get(route('prevention.public.media', $file))->assertNotFound();
        $this->post(route('prevention.admin.store'), $this->data())->assertForbidden();
        $this->post(route('prevention.admin.archive', $post))->assertForbidden();
    }

    public function test_invalid_or_script_uploads_and_arbitrary_embeds_are_rejected(): void
    {
        $this->oscar();
        $this->post(route('prevention.admin.store'), $this->data(['files' => [UploadedFile::fake()->createWithContent('ataque.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')]]))->assertSessionHasErrors('files.0');
        $this->post(route('prevention.admin.store'), $this->data(['video_url' => 'https://malicioso.example/video']))->assertSessionHasErrors('video_url');
        $this->assertDatabaseCount('prevention_posts', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_content_is_escaped_and_video_urls_are_canonicalized(): void
    {
        $post = $this->publication(['body' => '<script>alert("x")</script>']);
        $this->get(route('prevention.public.show', $post))->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert("x")</script>', false);
        $this->assertSame('https://www.youtube-nocookie.com/embed/abcdefghijk', PreventionPortalAccess::videoEmbed('https://youtu.be/abcdefghijk'));
        $this->assertNull(PreventionPortalAccess::videoEmbed('https://youtube.com.evil.example/watch?v=abcdefghijk'));
    }

    public function test_edit_collision_does_not_overwrite_changes_or_save_new_files(): void
    {
        $this->oscar();
        $post = $this->publication(['version' => 3]);
        $this->put(route('prevention.admin.update', $post), $this->data(['version' => 2, 'files' => [UploadedFile::fake()->image('foto.jpg')]]))->assertSessionHasErrors('title');
        $this->assertSame(3, $post->fresh()->version);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_admin_views_render_and_inactive_editor_has_no_access(): void
    {
        $oscar = $this->oscar();
        $post = $this->publication();
        $this->get(route('prevention.admin.create'))->assertOk()->assertSee('Guardar borrador');
        $this->get(route('prevention.admin.edit', $post))->assertOk()->assertSee('Vista previa guardada');
        $this->get(route('prevention.admin.categories'))->assertOk()->assertSee('Agregar categoría');
        $oscar->update(['activo' => false]);
        $this->actingAs($oscar->fresh());
        $this->get(route('prevention.admin.index'))->assertForbidden();
    }

    public function test_media_removal_is_scoped_and_a_public_category_cannot_be_hidden(): void
    {
        $this->oscar();
        $post = $this->publication();
        $other = $this->publication();
        $foreign = $this->pdf($other);
        $this->put(route('prevention.admin.update', $post), $this->data(['version' => $post->version, 'remove' => [$foreign->id]]))->assertSessionHasErrors('remove.0');
        Storage::disk('local')->assertExists($foreign->path);
        $this->assertSame(1, $other->media()->count());
        $category = $post->category;
        $this->put(route('prevention.admin.categories.update', $category), ['name' => $category->name, 'description' => 'Prueba', 'icon' => $category->icon, 'color' => $category->color, 'position' => 10, 'enabled' => 0])->assertSessionHasErrors('enabled');
        $this->assertTrue($category->fresh()->enabled);
    }

    public function test_image_can_be_published_then_removed_and_a_second_browser_adds_one_like(): void
    {
        $this->oscar();
        $this->post(route('prevention.admin.store'), $this->data(['intent' => 'publish', 'cover' => UploadedFile::fake()->image('portada.jpg')]))->assertRedirect();
        $post = PreventionPost::firstOrFail();
        $media = $post->media()->firstOrFail();
        $this->assertSame('image', $media->kind);
        $this->assertTrue($media->is_cover);
        $this->put(route('prevention.admin.update', $post), $this->data(['version' => $post->version, 'remove' => [$media->id]]))->assertRedirect();
        Storage::disk('local')->assertMissing($media->path);
        $this->assertSame(0, $post->media()->count());
        $post->refresh()->update(['status' => 'published']);
        $this->withCredentials();
        foreach (range(1, 2) as $n) {
            $this->withCookie('prevention_visitor', (string) Str::uuid())->putJson(route('prevention.public.like', $post), ['liked' => true])->assertOk()->assertJson(['count' => $n]);
        }
    }

    public function test_published_post_can_be_deleted_and_restored_as_a_private_draft_with_its_files(): void
    {
        $this->oscar();
        $post = $this->publication(['title' => 'Publicación que retiraremos']);
        $file = $this->pdf($post);
        $this->delete(route('prevention.admin.destroy', $post), ['version' => 1])->assertRedirect(route('prevention.admin.index'));
        $deleted = PreventionPost::withTrashed()->findOrFail($post->id);
        $this->assertTrue($deleted->trashed());
        $this->assertSame(2, $deleted->version);
        Storage::disk('local')->assertExists($file->path);
        $this->get(route('prevention.admin.index'))->assertOk()->assertViewHas('posts', fn ($p) => $p->total() === 0);
        $this->get(route('prevention.admin.index', ['status' => 'trash']))->assertOk()->assertSee($post->title)->assertSee('Recuperar borrador')->assertSee('Eliminada');
        $this->get(route('prevention.public.show', $post))->assertNotFound();
        $this->get(route('prevention.public.media', $file))->assertNotFound();
        $this->get(route('prevention.admin.edit', $post))->assertNotFound();
        $this->putJson(route('prevention.public.like', $post), ['liked' => true])->assertNotFound();
        $this->get('/prevencion?vista=biblioteca')->assertOk()->assertViewHas('resources', fn ($r) => $r->total() === 0);
        $this->post(route('prevention.admin.restore', $post), ['version' => $deleted->version])->assertRedirect(route('prevention.admin.index', ['status' => 'draft']));
        $restored = $post->fresh();
        $this->assertFalse($restored->trashed());
        $this->assertSame('draft', $restored->status);
        $this->assertSame(3, $restored->version);
        $this->assertSame(1, $restored->media()->count());
        $this->assertSame(['restored', 'deleted'], $restored->events()->pluck('action')->all());
        $this->get(route('prevention.public.show', $restored))->assertNotFound();
        $this->get(route('prevention.admin.index', ['status' => 'trash']))->assertOk()->assertSee('La papelera está vacía');
        $this->get(route('prevention.admin.preview', $restored))->assertOk()->assertSee('data-pdf-url', false);
        $this->get(route('prevention.public.media', $file))->assertOk();
    }

    public function test_deleted_posts_require_the_delete_permission_for_removal_and_recovery(): void
    {
        $this->oscar();
        $post = $this->publication();
        Gate::define('prevencion-publicaciones.eliminar', fn () => false);
        $this->delete(route('prevention.admin.destroy', $post), ['version' => 1])->assertForbidden();
        $this->assertFalse($post->fresh()->trashed());
        $post->delete();
        $this->post(route('prevention.admin.restore', $post), ['version' => 1])->assertForbidden();
        $other = User::create(['name' => 'Otro', 'email' => 'otro@saep.cl', 'activo' => true]);
        $this->actingAs($other)->get(route('prevention.admin.index', ['status' => 'trash']))->assertForbidden();
    }

    public function test_stale_delete_and_restore_do_not_change_the_latest_publication(): void
    {
        $this->oscar();
        $post = $this->publication(['version' => 3]);
        $this->delete(route('prevention.admin.destroy', $post), ['version' => 2])->assertSessionHasErrors('title');
        $this->assertFalse($post->fresh()->trashed());
        $post->delete();
        $this->post(route('prevention.admin.restore', $post), ['version' => 2])->assertSessionHasErrors('title');
        $this->assertTrue(PreventionPost::withTrashed()->find($post->id)->trashed());
        $this->assertSame(0, $post->events()->count());
    }

    public function test_drafts_and_archived_posts_can_also_be_deleted_and_restore_wont_accept_an_active_post(): void
    {
        $this->oscar();
        foreach (['draft', 'archived'] as $status) {
            $post = $this->publication(['status' => $status]);
            $this->post(route('prevention.admin.restore', $post), ['version' => 1])->assertNotFound();
            $this->delete(route('prevention.admin.destroy', $post), ['version' => 1])->assertRedirect();
            $this->assertTrue(PreventionPost::withTrashed()->find($post->id)->trashed());
        }
        $this->get(route('prevention.admin.index', ['status' => 'trash']))->assertOk()->assertViewHas('posts', fn ($p) => $p->total() === 2);
    }

    public function test_rich_body_and_emojis_survive_save_preview_and_public_reading(): void
    {
        $this->oscar();
        $html = '<h2>📌 Importante</h2><p>Usa <strong>negrita</strong>, <em>cursiva</em> y <span style="background-color: rgb(255, 243, 176)">resaltado</span>. 🦺✅</p><ul><li>Primer punto</li><li>Segundo punto</li></ul><p><a href="https://saep.cl">Más información</a></p>';
        $this->post(route('prevention.admin.store'), $this->data(['intent' => 'publish', 'body_format' => 'html', 'body_html' => $html, 'body' => 'texto provisional']))->assertRedirect();
        $post = PreventionPost::firstOrFail();
        $this->assertStringContainsString('<strong>negrita</strong>', $post->body_html);
        $this->assertStringContainsString('background-color:#fff3b0', $post->body_html);
        $this->assertStringContainsString('🦺✅', $post->body);
        $this->assertStringNotContainsString('<strong>', $post->body);
        $this->assertStringNotContainsString('texto provisional', $post->body);
        $this->get(route('prevention.public.show', $post))->assertOk()->assertSee('<strong>negrita</strong>', false)->assertSee('<ul><li>Primer punto</li>', false)->assertSee('🦺✅')->assertSee('pdr-rich-text');
        $this->get(route('prevention.admin.edit', $post))->assertOk()->assertSee('publication-body-editor', false)->assertSee('data-body-html', false)->assertSee('🦺✅');
        $this->get('/prevencion?q=Importante')->assertOk()->assertViewHas('posts', fn ($p) => $p->total() === 1)->assertSee('<strong>negrita</strong>', false);
    }

    public function test_rich_body_removes_active_markup_unsafe_links_and_arbitrary_styles(): void
    {
        $this->oscar();
        $html = '<p onclick="alert(1)">Texto ✅<strong onmouseover="alert(2)">válido</strong></p><script>alert(3)</script><svg onload="alert(4)"><text>svg</text></svg><img src="x" onerror="alert(5)"><iframe src="https://example.com"></iframe><p><a href="javascript:alert(6)">Enlace inseguro</a><span style="position:fixed;background-image:url(https://example.com);background-color:#fff3b0">Aviso</span></p>';
        $this->post(route('prevention.admin.store'), $this->data(['body_format' => 'html', 'body_html' => $html]))->assertRedirect();
        $post = PreventionPost::firstOrFail();
        foreach (['onclick', 'onmouseover', '<script', '<svg', '<img', '<iframe', 'javascript:', 'position:', 'background-image', 'alert('] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $post->body_html);
        }
        $this->assertStringContainsString('<strong>válido</strong>', $post->body_html);
        $this->assertStringContainsString('background-color:#fff3b0', $post->body_html);
        $this->assertStringContainsString('Enlace inseguro', $post->body);
    }

    public function test_empty_or_excessive_rich_body_is_validated_after_sanitizing(): void
    {
        $this->oscar();
        $this->post(route('prevention.admin.store'), $this->data(['intent' => 'publish', 'body_format' => 'html', 'body_html' => '<p><br></p><script>alert(1)</script>', 'body' => 'contenido falso']))->assertSessionHasErrors('body');
        $this->assertDatabaseCount('prevention_posts', 0);
        $this->post(route('prevention.admin.store'), $this->data(['body_format' => 'html', 'body_html' => '<p>'.str_repeat('a', 50001).'</p>', 'body' => '']))->assertSessionHasErrors('body');
        $this->assertDatabaseCount('prevention_posts', 0);
    }

    public function test_plain_text_updates_clear_stale_rich_content_and_public_render_is_defensive(): void
    {
        $this->oscar();
        $post = $this->publication(['body_html' => '<p><strong>Texto anterior</strong><script>alert(1)</script></p>']);
        $this->get(route('prevention.public.show', $post))->assertOk()->assertSee('<strong>Texto anterior</strong>', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->put(route('prevention.admin.update', $post), $this->data(['version' => 1, 'body' => 'Nuevo texto 🦺', 'body_format' => 'plain']))->assertRedirect();
        $this->assertNull($post->fresh()->body_html);
        $this->assertSame('Nuevo texto 🦺', $post->fresh()->body);
    }

    public function test_rich_feed_preview_keeps_emphasis_and_closes_truncated_markup(): void
    {
        $html = '<p><strong>Importante</strong>: '.str_repeat('contenido ', 60).'</p><p>Texto posterior</p>';
        $preview = PreventionPostBody::preview($html, 50);
        $this->assertStringContainsString('<strong>Importante</strong>', $preview);
        $this->assertStringContainsString('…</p>', $preview);
        $this->assertStringNotContainsString('Texto posterior', $preview);
        $this->assertLessThanOrEqual(51, mb_strlen(PreventionPostBody::text($preview)));
        $this->assertSame('<p>A B ✅</p>', PreventionPostBody::sanitize('<p>A&nbsp;B ✅</p>'));
    }
}
