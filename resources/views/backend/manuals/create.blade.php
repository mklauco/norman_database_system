<x-app-layout>
  <x-slot name="header">
    @include('backend.dashboard.header')
  </x-slot>

  <div class="py-4">
    <div class="w-full px-4 sm:px-6 lg:px-8">
      <h2 class="text-xl font-semibold text-gray-800 mb-4">New manual</h2>
      <form action="{{ route('manuals.store') }}" method="POST" class="space-y-6">
        @csrf
        
        @include('backend.manuals._form', ['isCreate' => true, 'cancelUrl' => route('manuals.index')])
      </form>
    </div>
  </div>
</x-app-layout>
