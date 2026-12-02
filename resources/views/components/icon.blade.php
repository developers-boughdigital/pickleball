{{-- Self-closing x-icon tags compile straight to Icon::svg(); this only renders for tags the precompiler skips. --}}
@props(['name'])

{{ App\Support\Icon::svg($name, $attributes->get('class'), $attributes->except('class')->getAttributes()) }}
