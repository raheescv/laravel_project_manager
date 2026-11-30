<?php

use Illuminate\Support\Facades\Blade;

/**
 * The product list's rows and shell sit on the card surface (white in light mode),
 * not on --bs-body-bg, which this theme uses for the grey page background.
 */
it('paints the product list panel with the card surface, not the page background', function (): void {
    $styles = Blade::render("<x-product.list-premium />@stack('styles')");

    expect($styles)
        ->toContain('--panel: var(--bs-component-bg);')
        ->not->toContain('--panel: var(--bs-body-bg);');
});

it('colours product names with the theme primary like the old list', function (): void {
    $styles = Blade::render("<x-product.list-premium />@stack('styles')");

    expect($styles)
        ->toContain('.pdx .ptable .name { font-weight: 600; color: var(--acc);')
        ->toContain('[data-bs-theme="dark"] .pdx .ptable .name { color: var(--acc-ink); }');
});
