import Alpine from 'alpinejs';
import registerCartStore from './cart';
import registerCompareStore from './compare';

window.Alpine = Alpine;

registerCartStore(Alpine);
registerCompareStore(Alpine);

Alpine.start();
