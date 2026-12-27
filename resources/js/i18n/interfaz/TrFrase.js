// Frase con HTML en línea cuyo orden cambia al traducir.
//
//   <TrFrase texto="Se genera un {0} a partir de los datos capturados.">
//     <template #0><strong>{{ tr('candidato') }}</strong></template>
//   </TrFrase>
//
// `texto` es la llave (la frase en español con huecos {0}, {1}…); cada hueco se llena con la ranura del mismo número,
// en el lugar que le toque en el idioma del usuario. En español pinta los mismos textos y etiquetas que la frase
// escrita a mano. Nunca se usa v-html con una traducción.
import { tr } from './index.js';

export default function TrFrase(props, { slots }) {
    const partes = String(tr(props.texto) ?? '').split(/\{(\d+)\}/);
    const hijos = [];
    partes.forEach((parte, i) => {
        if (i % 2 === 0) {
            if (parte) hijos.push(parte);
        } else if (slots[parte]) {
            hijos.push(...slots[parte]());
        }
    });
    return hijos;
}

TrFrase.props = { texto: { type: String, required: true } };
