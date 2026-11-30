<x-app-layout>
  <x-slot name="header">
    @include('bioassay.header')
  </x-slot>


  <div class="py-4">
    <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
      <div class="bg-white shadow-lg sm:rounded-lg">
        <div class="p-6 text-gray-900">

          <!-- Title -->
          <x-module-title>
            NORMAN Bioassays Monitoring Data Database
          </x-module-title>

          <!-- Description -->
          <p class="text-gray-700 leading-relaxed mb-4">
            The module delivers harmonized in vitro and in vivo biological effect data from global environmental monitoring campaigns. It enables users to search and filter toxicological endpoints across various environmental matrices. The platform bridges the gap between traditional chemical analysis and effect-based monitoring, supporting data submission and cross-referencing with other NORMAN modules such as <a href="{{ route('codhome.index') }}" class="link-lime-text">NORMAN EMPODAT Database - Chemical Occurrence Data</a>.
          </p>

          <!-- Subheading -->
          <h2 class="text-lg font-bold text-gray-800 mb-2"></h2>

          <p class="text-gray-700 leading-relaxed mb-4">

          </p>

          <!-- Bulleted List -->
          <ul class="list-disc list-inside text-gray-700 mb-4">

          </ul>

          <!-- Additional Information -->



        </div>


      </div>
    </div>
  </div>

</x-app-layout>
