<x-app-layout>
  <x-slot name="header">
    @include('backend.dashboard.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full px-4 sm:px-6 lg:px-8">
      <h2 class="text-xl font-semibold text-gray-800 mb-4">Edit manual</h2>
      <form action="{{ route('manuals.update', $manual) }}" method="POST" class="space-y-6">
        @csrf
        @method('PUT')
        @include('backend.manuals._form', ['isCreate' => false, 'cancelUrl' => route('manuals.show', $manual)])
      </form>
    </div>
  </div>
</x-app-layout>
