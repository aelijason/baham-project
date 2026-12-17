@props(['name'])
<span {{ $attributes->class(['profile-icon']) }} aria-hidden="true">@if(preg_match('/\A[a-z0-9-]+\z/D', $name) && is_file(resource_path('profile-icons/'.$name.'.svg'))){!! file_get_contents(resource_path('profile-icons/'.$name.'.svg')) !!}@else<x-registration-icon name="person" />@endif</span>
