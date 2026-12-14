import Alpine from 'alpinejs';
import registerCompareStore from './compare';

window.Alpine = Alpine;

registerCompareStore(Alpine);

Alpine.start();
