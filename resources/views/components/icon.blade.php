{{--
    An icon by name: <x-icon name="check" class="size-4" />. The icons live in App\Support\Icon.
    Self-closing tags are compiled straight to Icon::svg() (AppServiceProvider), so this
    component only renders for a tag the precompiler leaves alone.
--}}
@props(['name'])

{{ App\Support\Icon::svg($name, $attributes->get('class'), $attributes->except('class')->getAttributes()) }}
