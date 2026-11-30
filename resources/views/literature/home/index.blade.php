<x-app-layout>
  <x-slot name="header">
    @include('literature.header')
  </x-slot>
  
  
  <div class="py-4">
    <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">
          
          <!-- Title -->
          <x-module-title>
            Literature Chemical Exposure Database
          </x-module-title>
          
          <!-- Description -->
          <p class="text-gray-700 leading-relaxed mb-4">
            This module serves as a centralised repository of peer-reviewed chemical occurrence and exposure data extracted from scientific literature. It enables researchers and risk assessors to search and filter environmental concentrations, matrices, geographical locations, and analytical metadata across published studies. By systematically capturing literature-derived records alongside direct monitoring datasets, the module expands the chemical exposure evidence base and integrates with NORMAN Substance Database (SusDat) and other NORMAN prioritisation and risk assessment tools.
          </p>
          
        </div>
      </div>
    </div>
  </div>
  
</x-app-layout>

