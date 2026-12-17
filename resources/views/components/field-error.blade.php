@props(['name', 'bag' => 'default'])
<p {{ $attributes->class(['field-error']) }} id="{{ $attributes->get('id', $name.'-error') }}" aria-live="polite">{{ $errors->getBag($bag)->first($name) }}</p>
