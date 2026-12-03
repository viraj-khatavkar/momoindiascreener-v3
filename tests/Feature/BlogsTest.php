<?php

use App\Models\Blog;
use App\Models\User;

it('shows published blogs on the index page', function () {
    Blog::factory()->published()->count(3)->create();
    Blog::factory()->create(['is_published' => false]);

    $this->get('/blogs')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Blogs/Index')
            ->has('blogs.data', 3)
        );
});

it('shows the index page to guests', function () {
    $this->get('/blogs')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Blogs/Index'));
});

it('returns only the listing fields for a paid article', function (bool $signedIn) {
    $blog = Blog::factory()->published()->create([
        'is_paid' => true,
        'content' => 'This text belongs in the subscriber article.',
        'featured_image' => '/images/article-cover.jpg',
    ]);
    if ($signedIn) {
        $this->actingAs(User::factory()->create());
    }

    $this->get('/blogs')
        ->assertOk()
        ->assertDontSee($blog->content)
        ->assertInertia(fn ($page) => $page
            ->has('blogs.data', 1)
            ->has('blogs.data.0', fn ($summary) => $summary
                ->where('id', $blog->id)
                ->where('title', $blog->title)
                ->where('slug', $blog->slug)
                ->where('excerpt', $blog->excerpt)
                ->where('featured_image', $blog->featured_image)
                ->where('is_paid', true)
                ->has('published_at')
                ->missing('content')
            )
        );
})->with(['guest' => false, 'unpaid member' => true]);

it('shows a free blog to guests', function () {
    $blog = Blog::factory()->published()->free()->create();

    $this->get("/blogs/{$blog->slug}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Blogs/Show')
            ->where('blog.id', $blog->id)
            ->has('contentHtml')
        );
});

it('shows a free blog to logged-in users', function () {
    $blog = Blog::factory()->published()->free()->create();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get("/blogs/{$blog->slug}")
        ->assertOk();
});

it('denies guests access to a paid blog', function () {
    $blog = Blog::factory()->published()->create(['is_paid' => true]);

    $this->get("/blogs/{$blog->slug}")
        ->assertForbidden();
});

it('denies unpaid users access to a paid blog', function () {
    $blog = Blog::factory()->published()->create(['is_paid' => true]);
    $user = User::factory()->create(['is_paid' => false, 'is_newsletter_paid' => false]);

    $this->actingAs($user)
        ->get("/blogs/{$blog->slug}")
        ->assertForbidden();
});

it('allows paid users to access a paid blog', function () {
    $blog = Blog::factory()->published()->create(['is_paid' => true]);
    $user = User::factory()->create(['is_paid' => true]);

    $this->actingAs($user)
        ->get("/blogs/{$blog->slug}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('blog.content', $blog->content));
});

it('allows newsletter paid users to access a paid blog', function () {
    $blog = Blog::factory()->published()->create(['is_paid' => true]);
    $user = User::factory()->create(['is_paid' => false, 'is_newsletter_paid' => true]);

    $this->actingAs($user)
        ->get("/blogs/{$blog->slug}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('blog.content', $blog->content));
});

it('returns 404 for unpublished blogs', function () {
    $blog = Blog::factory()->create(['is_published' => false]);

    $this->get("/blogs/{$blog->slug}")
        ->assertNotFound();
});

it('returns 404 for non-existent slugs', function () {
    $this->get('/blogs/non-existent-slug')
        ->assertNotFound();
});

it('renders markdown content as HTML', function () {
    $blog = Blog::factory()->published()->free()->create([
        'content' => '# Hello World',
    ]);

    $this->get("/blogs/{$blog->slug}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('contentHtml', fn ($html) => str_contains($html, '<h1>Hello World</h1>'))
        );
});
