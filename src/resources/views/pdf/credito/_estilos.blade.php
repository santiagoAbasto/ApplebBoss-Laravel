{{-- Estilos del cuerpo del contrato. Los usan el PDF (dompdf: solo tablas) y la pantalla de firma en la tablet. --}}
<style>
  .ct-seccion { margin-top: 12px; page-break-inside: avoid; }
  .ct-titulo { font-size: 10px; font-weight: bold; letter-spacing: .8px; text-transform: uppercase; margin: 0 0 5px; }
  .ct-tabla { width: 100%; border-collapse: collapse; }
  .ct-tabla td, .ct-tabla th { border: 1px solid #d9d9d9; padding: 4px 6px; text-align: left; vertical-align: top; }
  .ct-tabla th { background: #f3f3f3; font-weight: bold; }
  .ct-tabla .num { text-align: right; white-space: nowrap; }
  .ct-rotulo { color: #5f6368; width: 34%; }
  .ct-destacado td { font-weight: bold; background: #f7fbe6; }
  .ct-borrador { border: 2px dashed #b45309; color: #b45309; font-weight: bold; text-align: center; padding: 6px; margin-top: 10px; }
  .ct-clausulas p { margin: 0 0 6px; text-align: justify; }
  .ct-notario { border: 1px dashed #5f6368; border-radius: 10px; padding: 8px 10px; margin-top: 14px; min-height: 70px; page-break-inside: avoid; }

  /* Pagarés: uno por hoja */
  .pg-hoja { padding-top: 6px; }
  .pg-titulo { font-size: 24px; font-weight: bold; letter-spacing: 3px; text-align: center; margin-top: 10px; }
  .pg-sub { font-size: 11px; text-align: center; color: #5f6368; margin: 2px 0 14px; }
  .pg-texto { font-size: 10.5px; line-height: 1.6; text-align: justify; margin: 0 0 9px; }
  .pg-notario { border: 1px dashed #5f6368; border-radius: 10px; padding: 8px 10px; margin-top: 18px; min-height: 60px; font-size: 9px; color: #5f6368; }
</style>
