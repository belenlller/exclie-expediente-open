// Cargadores perezosos de los diccionarios de la interfaz: Vite parte cada ./diccionarios/<idioma>/<área>.js en su
// propio archivo y aquí solo deja la función que lo descarga. Nada se descarga si el usuario está en español.
// Va aparte de index.js porque import.meta.glob solo existe al compilar con Vite (las pruebas de Node importan index.js).
import { registrarCargadores } from './index.js';

registrarCargadores(import.meta.glob('./diccionarios/*/*.js'));
