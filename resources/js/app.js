import './bootstrap';
import './echo';
import './washing-machine';

// Alpine is bundled with and started by Livewire (@livewireScripts in the
// layout) as of Livewire v3+. Importing/starting a second copy here would
// create two competing Alpine instances.

// Sidebar links use wire:navigate: Livewire swaps the page in place instead
// of a full reload, so this bundle (and window.Echo) lives on across pages
// while every page's Alpine components are rebuilt. Their init() subscribes
// to Echo channels again, so leave the old page's channels first -- otherwise
// each visit stacks another listener (e.g. one notification bumping the
// bell count several times).
document.addEventListener('livewire:navigating', () => {
    window.Echo?.leaveAllChannels();
});

import { Chart, registerables } from 'chart.js';
Chart.register(...registerables);
window.Chart = Chart;
