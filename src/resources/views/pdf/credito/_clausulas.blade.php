{{--
    CLÁUSULAS DEL CONTRATO DE COMPRAVENTA A PLAZOS CON RESERVA DE PROPIEDAD
    Se usa en el PDF del contrato (pdf/credito/contrato) y en la pantalla de firma (creditos/firma): el cliente lee
    exactamente lo mismo que firma. Trato de «usted». Castellano claro (Ley 453, art. 21).

    Antes de usarlo con clientes: lo revisa un abogado boliviano y el modelo se presenta para su aprobación al
    Viceministerio de Defensa de los Derechos del Usuario y del Consumidor (Ley 453, arts. 19.II y 40 inc. e).

    Es una venta a plazos con precio de lista: el precio a crédito es un precio cerrado, sin interés compensatorio.
    Bases legales (para quien lo revise): mora CC 347 y tope CC 409; reserva de propiedad
    CC 585 y CCom 839-841; resolución CC 569, 570, 572; fianza CC 920, 922, 925; pagaré CCom 592-599; reconocimiento de
    firmas CPC 306, CC 1297, 1301; prueba electrónica Ley 164, art. 87; registro de IMEI DS 353 y RAR ATT 0115/2009;
    datos personales DS 1793, art. 56 y CPE 21 y 130; cobranza Ley 453, art. 23 inc. f; cláusulas abusivas Ley 453, art. 22.

    Variables: las de App\Support\Creditos\Cartera::datos() (ver el comentario de pdf/credito/contrato).
--}}
@php
  $letras = fn ($monto) => \App\Support\MontoEnLetras::bolivianos($monto);
  $mora = number_format((float) $plan['mora'], 2, ',', '.');
  $hayGarante = ! empty($cliente['garante']['nombre'] ?? null);
  $hayPermuta = ! empty($permutas ?? []);
  $mesesGarantia = $equipo['garantia_meses'] ?? null;
  $descEquipo = collect([
      $equipo['nombre'], $equipo['capacidad'], $equipo['color'] ? 'color ' . $equipo['color'] : null,
      'condición ' . ($equipo['condicion'] ?: '—'), $equipo['sim'], $equipo['bateria'] ? 'batería al ' . $equipo['bateria'] : null,
      $equipo['imei_1'] ? 'IMEI 1 ' . $equipo['imei_1'] : null, $equipo['imei_2'] ? 'IMEI 2 ' . $equipo['imei_2'] : null,
      $equipo['numero_serie'] ? 'número de serie ' . $equipo['numero_serie'] : null,
  ])->filter()->implode(', ');
  $n = 0;
  $num = function () use (&$n) {
      $ordinales = ['PRIMERA', 'SEGUNDA', 'TERCERA', 'CUARTA', 'QUINTA', 'SEXTA', 'SÉPTIMA', 'OCTAVA', 'NOVENA', 'DÉCIMA',
          'UNDÉCIMA', 'DUODÉCIMA', 'DECIMOTERCERA', 'DECIMOCUARTA', 'DECIMOQUINTA', 'DECIMOSEXTA', 'DECIMOSÉPTIMA',
          'DECIMOCTAVA', 'DECIMONOVENA', 'VIGÉSIMA', 'VIGÉSIMA PRIMERA', 'VIGÉSIMA SEGUNDA', 'VIGÉSIMA TERCERA'];
      return $ordinales[$n++] ?? (string) $n;
  };
@endphp
<div class="ct-clausulas">

  <p><b>{{ $num() }} (Las partes).</b>
    <b>EL VENDEDOR:</b> {{ $vendedor['razon_social'] }}, con NIT {{ $vendedor['nit'] }}, con domicilio en {{ $vendedor['domicilio'] ?: '—' }},
    representado por {{ $vendedor['representante'] ?: '—' }}, con C.I. {{ $vendedor['ci'] ?: '—' }}.
    <b>EL COMPRADOR:</b> {{ $cliente['nombre'] }}, con C.I. {{ $cliente['ci'] }}@if ($cliente['fecha_nacimiento']), nacido el {{ $cliente['fecha_nacimiento'] }}@endif,
    con domicilio en {{ $cliente['domicilio'] }}, {{ $cliente['ciudad'] }}, teléfono {{ $cliente['telefono'] }} y correo {{ $cliente['correo'] }}@if ($cliente['ocupacion']), de ocupación {{ $cliente['ocupacion'] }}@endif.
    @if ($hayGarante)
      <b>EL GARANTE:</b> {{ $cliente['garante']['nombre'] }}, con C.I. {{ $cliente['garante']['ci'] }}, con domicilio en {{ $cliente['garante']['domicilio'] }}
      y teléfono {{ $cliente['garante']['telefono'] }}.
    @endif
    Las partes son mayores de edad, hábiles por derecho y celebran este contrato por su libre voluntad.
  </p>

  <p><b>{{ $num() }} (Objeto).</b> EL VENDEDOR vende a EL COMPRADOR, en la modalidad de venta a plazos con reserva de propiedad,
    el equipo descrito en este contrato: {{ $descEquipo }}.
    EL COMPRADOR declara que revisó el equipo, que lo recibe funcionando y en el estado descrito, y que su firma vale como acta de entrega.
    Esta es una venta a plazos de un equipo propio de EL VENDEDOR: no es un préstamo de dinero.
  </p>

  <p><b>{{ $num() }} (Precio).</b> El precio de venta del equipo a plazos es de {{ $bs($plan['precio']) }} ({{ $letras($plan['precio']) }}),
    el de la lista de precios a plazos que EL VENDEDOR publica para el plazo elegido. Es un precio cerrado: no lleva intereses,
    comisiones, gastos ni recargos de ningún otro tipo.
    @if ($hayPermuta)
      Como parte del pago, EL COMPRADOR entrega
      {{ collect($permutas)->map(fn ($p) => $p['nombre'] . (! empty($p['identificacion']) ? ' (' . $p['identificacion'] . ')' : '') . ', valorado en ' . $bs($p['valor']))->implode('; ') }},
      que pasa a ser de EL VENDEDOR desde hoy. El valor reconocido de {{ $bs($plan['valor_permuta']) }} se descuenta del precio.
    @endif
    El monto que se paga en cuotas es de {{ $bs($plan['monto_financiado']) }} ({{ $letras($plan['monto_financiado']) }}).
  </p>

  <p><b>{{ $num() }} (Forma de pago).</b> EL COMPRADOR paga en {{ $plan['cuotas'] }} cuotas
    @if ($plan['cuotas_iguales']) iguales @endif según el cronograma de este contrato, que es parte de él.
    @if ($plan['primera_al_firmar']) La primera cuota se paga hoy, al firmar y recibir el equipo; las demás, una por mes. @endif
    Cada cuota vence en la fecha que indica el cronograma. EL COMPRADOR paga en la tienda o por QR o transferencia a la cuenta a
    nombre de EL VENDEDOR que este le informe por sus canales oficiales; EL VENDEDOR no se responsabiliza por pagos hechos a terceros.
    Por cada pago, EL VENDEDOR entrega gratis una constancia, por escrito o por correo.
  </p>

  <p><b>{{ $num() }} (Pago anticipado).</b> EL COMPRADOR puede pagar antes de tiempo una o más cuotas, o todo el saldo, sin ninguna
    penalidad. Si paga todo el saldo por adelantado, se le descuenta la parte del precio a plazos que corresponde a los meses que todavía
    no corrieron.
  </p>

  <p><b>{{ $num() }} (Atraso).</b> Si una cuota no se paga en su fecha, EL COMPRADOR queda en mora. Durante el atraso, el monto vencido
    genera un interés moratorio de {{ $mora }} % mensual, calculado por días y sin capitalizarse (artículos 347 y 409 del Código Civil).
    El atraso no genera multas, comisiones ni gastos de cobranza.
  </p>

  <p><b>{{ $num() }} (Reserva de propiedad).</b> Conforme al artículo 585 del Código Civil y a los artículos 839 a 841 del Código de
    Comercio, EL VENDEDOR conserva la propiedad del equipo hasta que EL COMPRADOR pague la última cuota. EL COMPRADOR adquiere la
    propiedad recién con ese pago, pero desde la entrega asume los riesgos del equipo: su pérdida, robo o daño no lo liberan de pagar.
    Mientras dure el crédito, los IMEI y el número de serie del equipo quedan registrados a nombre de EL VENDEDOR en el Registro de
    Propiedad de Equipos Terminales Móviles de la operadora (Decreto Supremo 353), y EL COMPRADOR se compromete a colaborar con ese registro.
  </p>

  <p><b>{{ $num() }} (Pago total y traspaso).</b> Cuando EL COMPRADOR pague la totalidad, EL VENDEDOR, sin costo y dentro de los cinco
    días hábiles siguientes: (a) le entrega la constancia de cancelación total; (b) levanta la reserva de propiedad; (c) traspasa a su
    nombre el registro de los IMEI del equipo ante la operadora; @if (! empty($plan['mdm'])) (d) retira el equipo de la herramienta de
    administración de la cláusula correspondiente; @endif y le devuelve o anula los pagarés firmados. Desde entonces, EL COMPRADOR es
    propietario del equipo al 100 %.
  </p>

  <p><b>{{ $num() }} (Obligaciones de EL COMPRADOR mientras dure el crédito).</b> EL COMPRADOR se obliga a: (a) cuidar el equipo con
    diligencia y usarlo de forma normal; (b) no venderlo, cederlo, prestarlo, alquilarlo, empeñarlo ni darlo en garantía; (c) no alterar
    sus IMEI, su número de serie, sus piezas ni, si corresponde, la herramienta de administración; (d) no sacarlo del país sin
    autorización escrita de EL VENDEDOR (artículo 840 del Código de Comercio); (e) avisar por escrito cualquier cambio de domicilio,
    teléfono o correo dentro de los cinco días; y (f) si el equipo se pierde o es robado, avisar a EL VENDEDOR dentro de las 24 horas y
    presentar la denuncia que corresponda, para que el propietario registrado pida su bloqueo.
  </p>

  <p><b>{{ $num() }} (Garantía del equipo).</b> El equipo tiene la garantía de la tienda{{ $mesesGarantia ? ' de ' . $mesesGarantia . ' meses' : '' }},
    con las condiciones de la hoja de garantía que se entrega con este contrato. Un reclamo de garantía no suspende los pagos, salvo que
    EL VENDEDOR no repare ni reemplace el equipo dentro del plazo de la garantía.
  </p>

  <p><b>{{ $num() }} (Incumplimiento).</b> Se considera incumplimiento grave: (a) el atraso de más de quince días calendario en cualquier
    cuota; (b) vender, ceder, empeñar o entregar a otro el equipo; (c) haber dado datos o documentos falsos para obtener el crédito;
    @if (! empty($plan['mdm'])) (d) quitar o desactivar la herramienta de administración del equipo; @endif o el incumplimiento de las
    obligaciones de la cláusula sobre obligaciones de EL COMPRADOR. En ese caso, EL VENDEDOR puede elegir una de estas vías:
    <br>(1) <b>Pago del saldo:</b> exigir el pago inmediato de todo el saldo pendiente, más el interés moratorio de las cuotas vencidas,
    porque EL COMPRADOR pierde el beneficio del plazo; o
    <br>(2) <b>Resolución:</b> dar por resuelto el contrato de pleno derecho, comunicándole por escrito a EL COMPRADOR que se vale de esta
    cláusula (artículo 569 del Código Civil). Resuelto el contrato, EL COMPRADOR devuelve el equipo dentro de las 48 horas, con sus
    accesorios y en el estado en que lo recibió, salvo el desgaste normal. EL VENDEDOR le devuelve lo pagado menos una compensación
    equitativa por el uso, igual a la diferencia entre el precio de venta del equipo y su valor de reventa al momento de la devolución,
    más el costo de reparar los daños que no sean desgaste normal (artículo 585.III del Código Civil y artículo 841 del Código de
    Comercio). Si EL COMPRADOR no devuelve el equipo, EL VENDEDOR puede pedir judicialmente su entrega y su secuestro.
    <br>Antes de usar cualquiera de estas vías, EL VENDEDOR le enviará a EL COMPRADOR un aviso escrito con un plazo de cinco días para ponerse al día.
  </p>

  <p><b>{{ $num() }} (Pagarés).</b> En garantía de las cuotas pendientes, EL COMPRADOR firma un pagaré por cada una, a la orden de
    EL VENDEDOR, por el monto y con el vencimiento del cronograma. Los pagarés no reemplazan este contrato: lo garantizan. Cada pago se
    imputa a la cuota y al pagaré correspondientes, y los pagarés pagados se devuelven o se anulan.
  </p>

  @if ($hayGarante)
    <p><b>{{ $num() }} (Garante).</b> EL GARANTE se constituye en fiador solidario de EL COMPRADOR por todas las obligaciones de este
      contrato, hasta el monto total a pagar de {{ $bs($plan['total']) }}, y renuncia a los beneficios de excusión y de división
      (artículos 920, 922 y 925 del Código Civil). EL VENDEDOR puede cobrarle directamente la cuota impaga después del aviso de
      la cláusula de incumplimiento. EL GARANTE también puede firmar como avalista de los pagarés.
    </p>
  @endif

  @if (! empty($plan['mdm']))
    <p><b>{{ $num() }} (Administración del equipo).</b> Mientras dure el crédito, el equipo queda registrado en la herramienta de
      administración de equipos de EL VENDEDOR. EL COMPRADOR acepta que, solo en caso de incumplimiento grave y después del aviso escrito
      de cinco días, EL VENDEDOR restrinja el uso del equipo (por ejemplo, poniéndolo en modo bloqueado con un mensaje para comunicarse con
      la tienda). EL VENDEDOR no usa esta herramienta para leer, copiar ni borrar los datos personales de EL COMPRADOR, ni para
      publicarlos. La restricción se levanta dentro de las 24 horas siguientes a que EL COMPRADOR se ponga al día, y la administración se
      retira al pagar la última cuota.
    </p>
  @endif

  <p><b>{{ $num() }} (Datos personales y documentos).</b> EL COMPRADOR autoriza a EL VENDEDOR, de forma previa, expresa y por escrito
    (artículo 56 del Decreto Supremo 1793), a guardar y usar sus datos y las copias de los documentos que entregó (carnet, comprobantes
    de trabajo o de ingresos, croquis del domicilio y factura de servicios) solo para evaluar, administrar y cobrar este crédito y, si
    hace falta, para las acciones legales. Solo los ve el personal autorizado de EL VENDEDOR y, cuando corresponda, el notario o el juez.
    No se entregan a otros sin su consentimiento o una orden judicial. EL COMPRADOR puede pedir en cualquier momento acceder a sus datos,
    corregirlos o, cuando el crédito termine, eliminarlos (artículo 130 de la Constitución). Las referencias personales se contactan solo
    para ubicar a EL COMPRADOR y no se les informa sobre su deuda.
  </p>

  <p><b>{{ $num() }} (Cobranza).</b> EL VENDEDOR solo cobra a EL COMPRADOR y, si corresponde, a EL GARANTE: por teléfono, WhatsApp,
    correo o nota escrita, de lunes a sábado entre las 8:00 y las 20:00. Nunca publica la deuda ni datos de EL COMPRADOR, ni la comunica a
    su familia, a su trabajo ni a terceros (artículo 23, inciso f, de la Ley 453). Fuera de eso, solo usa las vías de este contrato y de la ley.
  </p>

  @if (! empty($firma['buro'] ?? null) || ! empty($plan['buro'] ?? null))
    <p><b>{{ $num() }} (Buró de información).</b> En documento aparte, EL COMPRADOR autorizó que, si incumple, su deuda se reporte a un
      buró de información crediticia autorizado por la ASFI. EL VENDEDOR le avisará por escrito antes de reportarla y actualizará el
      reporte cuando pague.
    </p>
  @endif

  @if (! empty($plan['ciudad_entrega']))
    <p><b>{{ $num() }} (Entrega).</b> El equipo se entrega en {{ $plan['ciudad_entrega'] }}{{ ! empty($plan['envio_sin_costo']) ? ', con envío sin
      costo para EL COMPRADOR' : '' }}. La firma de EL COMPRADOR al recibirlo, o su confirmación escrita de recepción, vale como acta de entrega.
    </p>
  @endif

  <p><b>{{ $num() }} (Comunicaciones).</b> Las partes aceptan como válidos para avisos y notificaciones los domicilios, teléfonos (incluido
    WhatsApp) y correos de este contrato. EL VENDEDOR le envía a EL COMPRADOR una copia completa de este contrato y del cronograma a su correo.
  </p>

  <p><b>{{ $num() }} (Firma).</b> Este contrato se firma en dos ejemplares en papel, cuyas firmas las partes podrán reconocer ante
    notario, y además se registra con firma electrónica en una tablet o celular, con la fecha, la hora y los datos técnicos que figuran al
    pie. La copia electrónica sirve como prueba de lo acordado (artículo 87 de la Ley 164).
  </p>

  <p><b>{{ $num() }} (Reclamos).</b> EL COMPRADOR puede hacer cualquier reclamo en la tienda, por WhatsApp o al correo
    {{ config('documentos.correo') }}. También puede acudir al Viceministerio de Defensa de los Derechos del Usuario y del Consumidor.
  </p>

  <p><b>{{ $num() }} (Ley y jueces).</b> Este contrato se rige por las leyes de Bolivia. Para cualquier controversia, las partes se someten a
    los jueces de la ciudad de {{ $ciudad }}.
  </p>

  <p><b>{{ $num() }} (Conformidad).</b> Las partes{{ $hayGarante ? ' y EL GARANTE' : '' }} leyeron este contrato, entendieron su contenido y lo
    firman en señal de conformidad en {{ $ciudad }}@if ($firma), el {{ $firma['fecha'] }}@endif.
  </p>
</div>
