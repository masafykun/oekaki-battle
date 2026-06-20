import './echo';
import Alpine from 'alpinejs';
import { room } from './game';

window.Alpine = Alpine;
Alpine.data('room', room);
Alpine.start();
