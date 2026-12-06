<p {{ $attributes->merge(['class' => 'mt-1 text-sm text-gray-600']) }}>
    At least 12 characters, with upper- and lower-case letters and a number. It must not contain the word "norman". Passwords found in known data breaches are not accepted.
    Example: <span class="font-mono text-gray-800">{{ $example }}</span> (this example cannot be used, make up your own).
</p>
