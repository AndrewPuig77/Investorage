<?php // The text of help.php in Spanish. A change there belongs here too. ?>
      <nav class="toc" aria-label="Temas de ayuda"><a href="#start">Primeros pasos</a><a href="#find">Buscar cualquier cosa</a><a href="#day">Tus tareas</a><a href="#inventory">Inventario</a><a href="#map">Mapa del almacén</a><a href="#lowstock">Poco stock</a><a href="#incoming">Pedidos de entrada</a><a href="#outgoing">Pedidos de salida</a><a href="#reports">Informes</a><a href="#roles">Roles</a><a href="#team">Equipo y cuenta</a><a href="#problems">Problemas</a></nav>

      <div class="topics">
      <section class="topic" id="start">
        <h2>Primeros pasos</h2>
        <p>Todos en un almacén comparten el mismo stock, los mismos pedidos y el mismo historial.</p>
        <ul>
          <li><b>Crear un almacén:</b> regístrate y elige <b>Crear uno nuevo</b>. Serás su administrador y le pondrás nombre y contraseña.</li>
          <li><b>Unirte a uno:</b> regístrate, elige <b>Unirme al de mi equipo</b> y escribe el nombre y la contraseña que te dio tu administrador. Después un administrador te deja entrar.</li>
          <li><b>Traer tu stock:</b> <a href="stockImport.php">importa una hoja de cálculo</a> de cualquier programa. Tus estantes se pueden dibujar a partir de ella.</li>
          <li><b>¿Solo quieres mirar?</b> <a href="actions/createDemoAccount.php">Prueba la demostración</a>. Abre un almacén de ejemplo y lo borra cuando cierras sesión.</li>
        </ul>
      </section>

      <section class="topic" id="find">
        <h2>Buscar cualquier cosa</h2>
        <p>Pulsa <b>/</b> en cualquier página, o elige <b>Buscar</b> en el menú. Escribe un nombre, SKU, número de pedido, proveedor, cliente o estante, o la página que quieres.</p>
        <p>¿No tiene etiqueta? Elige ahí <b>Buscar por foto</b> y toma una foto del artículo. Encuentra los artículos que tienen una foto en su página, así que agrega una a los que más se confunden.</p>
        <p>Hay más atajos de teclado, como <b>G</b> y luego <b>I</b> para Inventario.<?php if ($isSignedIn): ?> <button type="button" class="btn-row" data-keys>Ver todos</button><?php endif; ?></p>
      </section>

      <section class="topic" id="day">
        <h2>Tus tareas</h2>
        <p><a href="work.php">Tus tareas</a> muestra lo que hay que hacer ahora: entregas por recibir, stock por guardar, pedidos por recoger y empacar, y estantes por contar.</p>
        <ul>
          <li><b>Escanea un artículo</b> arriba para moverlo, contarlo o cambiarlo.</li>
          <li><b>Dar una tarea a alguien:</b> elige su nombre en ella. Pasa al principio de su lista.</li>
          <li><b>Recoger varios pedidos en un solo recorrido:</b> márcalos y recógelos juntos. En cada estante se indica cuántos van para cada pedido.</li>
          <li><b>Empacar:</b> escanea cada cosa al ponerla en la caja. Te avisa si algo no es del pedido.</li>
          <li><b>Guardar stock:</b> cada artículo viene con un estante que le va bien. Acéptalo o elige otro.</li>
        </ul>
      </section>

      <section class="topic" id="inventory">
        <h2>Inventario</h2>
        <p>Tus artículos están en <a href="searchInventory.php">Inventario</a>. Elige el nombre de un artículo para ver sus fotos, dónde está, a qué ritmo sale y todo lo que ha pasado con él.</p>
        <h3>Buscar un artículo</h3>
        <ul>
          <li>Escribe un nombre, SKU, categoría o estante. La lista cambia mientras escribes.</li>
          <li>Filtra por categoría, estado o proveedor, o elige <b>Poco stock</b>. <b>Guardar esta búsqueda</b> la deja a un clic.</li>
          <li>Elige el encabezado de una columna para ordenar por ella.</li>
        </ul>
        <h3>Agregar, editar y quitar</h3>
        <ul>
          <li><b>Agregar un artículo</b> pide nombre, SKU, stock y precio. Si el SKU ya existe, se abre ese artículo.</li>
          <li><b>Ajustar</b> es para cuando sacaste o metiste algunos. Indica cuántos y por qué.</li>
          <li><b>Cambiar muchos a la vez:</b> marca artículos y elige <b>Cambiar</b> para poner su categoría, proveedor, precio o nivel de aviso.</li>
          <li><b>Deshacer</b> aparece después de cambiar algo y lo deja como estaba. Si alguien cambió el artículo después, no se toca.</li>
        </ul>
        <h3>Precio de venta y costo</h3>
        <p>Tú pones el <b>precio de venta</b>, y un pedido nunca lo cambia. El <b>costo</b> es lo que pagas por uno, y se actualiza al recibir un pedido. Un artículo nuevo empieza con un precio de venta igual a su costo, así que revísalo después de la primera entrega.</p>
        <h3>Importar una hoja de cálculo</h3>
        <p><a href="stockImport.php">Importar stock</a> lee un archivo de Excel o CSV de cualquier programa. Los nombres de tus columnas no importan. Ves qué se entendió de cada columna, corriges lo que esté mal, y solo entonces guardas. Después se puede deshacer una importación completa.</p>
        <h3>Contar tu stock</h3>
        <ol>
          <li>Abre <a href="stockCounts.php">Contar tu stock</a> y elige un rack, una categoría, o los artículos que llevan más tiempo sin contarse.</li>
          <li>Ve de ubicación en ubicación y escribe cuántos ves, o escanéalos uno por uno.</li>
          <li>Un administrador o encargado mira las diferencias y elige <b>Actualizar el stock</b>.</li>
        </ol>
        <p>Solo ves lo esperado después de escribir tu número. Varias personas pueden contar a la vez mientras el almacén sigue trabajando. Un administrador también puede pedir que se cuenten unos pocos artículos cada cierto tiempo.</p>
        <h3>Lotes y vencimientos</h3>
        <ul>
          <li>Agrégalos cuando llega una entrega, o al editar un artículo.</li>
          <li>Lo que vence primero sale primero, y el stock vencido no se puede enviar.</li>
          <li>Si se retira un lote del mercado, busca su número en <a href="batches.php">Lotes y vencimientos</a>. Verás cuánto queda y qué clientes lo recibieron.</li>
        </ul>
        <h3>Códigos de barras y etiquetas</h3>
        <ul>
          <li>Elige <b>Escanear</b> junto a un buscador para usar tu cámara. La imagen se queda en tu teléfono. Un lector de mano funciona en el mismo cuadro.</li>
          <li>El código de barras del fabricante va en el campo <b>Código de barras</b> del artículo. Sin él, el SKU es el código de barras.</li>
          <li>Marca artículos y elige <b>Imprimir etiquetas</b>, o abre un rack en el mapa para etiquetas de estante. Sirven para hojas Avery e impresoras de etiquetas.</li>
        </ul>
      </section>

      <section class="topic" id="map">
        <h2>Mapa del almacén</h2>
        <p>El <a href="warehouseMap.php">mapa</a> muestra tu sitio, cada edificio y cada rack de frente.</p>
        <ul>
          <li><b>Busca</b> un artículo o una ubicación y se iluminan todos los lugares donde está.</li>
          <li><b>Vacío</b> muestra dónde hay espacio. <b>Movimiento</b> muestra a qué estantes se va más, para que acerques lo que más se vende.</li>
          <li><b>Dibujarlo</b> (administradores y encargados): elige <b>Cambiar el mapa</b>, luego <b>Agregar un rack</b>, y arrastra en el suelo. <b>Agregar más iguales</b> llena un pasillo.</li>
          <li><b>Las ubicaciones se nombran solas:</b> B-2-3 es rack B, módulo 2, estante 3, contando desde abajo.</li>
          <li><b>Muévete</b> arrastrando. Usa la rueda o dos dedos para acercar, y arrastra con el botón derecho o con dos dedos para girar.</li>
          <li>Un rack no se puede quitar mientras tenga stock.</li>
        </ul>
        <p>Cuando el stock baja sin elegir una ubicación, primero salen las unidades sin guardar y luego las ubicaciones con menos unidades.</p>
      </section>

      <section class="topic" id="lowstock">
        <h2>Poco stock</h2>
        <p>Cada artículo tiene un <b>nivel de aviso</b>. Si está en ese nivel o por debajo, dice <span class="pill pill-low">Poco stock</span>. Si le faltan 10 o menos para llegar, dice <span class="pill pill-watch">Bajando</span>.</p>
        <ol>
          <li>Abre <a href="searchInventory.php?stock=low">Poco stock</a> y elige <b>Pedir más de estos</b>, o marca los artículos que quieres.</li>
          <li>Las cantidades se calculan según el ritmo de cada artículo y lo que tarda su proveedor. Cámbialas si quieres.</li>
          <li>Deja vacío <b>¿De quién?</b> para pedir cada artículo a su proveedor habitual. Cada proveedor recibe un pedido.</li>
        </ol>
      </section>

      <section class="topic" id="incoming">
        <h2>Pedidos de entrada</h2>
        <h3>Agregar un pedido</h3>
        <ul>
          <li><a href="newOrder.php">Agrega un pedido</a>, escribe o escanea cada artículo e indica cuántos. Ahí también puedes agregar algo nuevo.</li>
          <li><b>Leerlo de un archivo</b> toma las líneas del archivo de Excel o CSV de tu proveedor. Revísalas y guarda.</li>
          <li><b>Pedir lo mismo otra vez</b>, en un pedido que ya hiciste, empieza uno nuevo con los mismos artículos. Los <a href="regular.php">pedidos periódicos</a> te avisan cuando toca.</li>
          <li>Te avisamos si algo del pedido ya está en camino.</li>
        </ul>
        <h3>Recibir una entrega</h3>
        <ol>
          <li>Elige <b>Recibir</b> cuando llegue.</li>
          <li>Elige <b>Llegó todo</b> en cada línea, o escribe cuántos llegaron. Puedes cambiar un costo y agregar fotos de los daños.</li>
          <li>Si falta algo, indica si <b>viene después</b> o <b>no viene</b>. Lo que viene después sigue en camino.</li>
          <li><b>Agregar al stock</b> pone lo que llegó en tu inventario. Después imprime etiquetas o guárdalo.</li>
        </ol>
        <h3>Proveedores</h3>
        <p><a href="contacts.php?kind=supplier">Proveedores</a> guarda sus datos, sus pedidos y si suelen llegar a tiempo. Cuando un pedido se retrasa, su página tiene un mensaje listo para enviarles.</p>
      </section>

      <section class="topic" id="outgoing">
        <h2>Pedidos de salida</h2>
        <ul>
          <li>Los administradores y encargados eligen <b>Enviar stock</b> en <a href="exportWarehouseView.php">Pedidos</a>, e indican a dónde y cuántos.</li>
          <li><b>Crear una lista de recolección</b> cuando alguien todavía tiene que recogerlo. <b>Enviar ahora</b> lo saca de tu stock enseguida.</li>
          <li>Lo que está en una lista de recolección sigue en tu stock hasta que se envía, pero nadie puede enviarlo a otro lugar.</li>
          <li>Borrar un envío solo quita el registro. El stock no vuelve a sumarse.</li>
        </ul>
        <h3>Recoger con una lista</h3>
        <ol>
          <li>Muestra el siguiente estante, cuántos tomar y el camino más corto en el mapa.</li>
          <li>Elige <b>Tengo los…</b>, o <b>Aquí no hay suficientes</b> e indica cuántos encontraste.</li>
          <li><b>Enviar</b>, al final, saca de tu stock lo que recogiste.</li>
        </ol>
        <h3>Devoluciones</h3>
        <p>Abre el pedido, o <a href="returns.php">Devoluciones</a>, y elige <b>Devolvieron algo</b>. Indica por qué, agrega fotos y elige si vuelve al stock o está dañado.</p>
        <h3>Clientes</h3>
        <p><a href="contacts.php?kind=customer">Clientes</a> guarda cada lugar al que envías. Si alguien está dos veces, abre uno y elige <b>Quitar o unir con otro</b>.</p>
        <h3>Shopify y QuickBooks</h3>
        <p><a href="connections.php">Shopify y QuickBooks</a> funcionan con los archivos que esos programas exportan e importan, así que no se conecta ninguna cuenta. Los pedidos de Shopify se convierten en listas de recolección, tu stock vuelve a Shopify, y lo que enviaste y recibiste va a QuickBooks como facturas y cuentas por pagar.</p>
      </section>

      <section class="topic" id="reports">
        <h2>Informes</h2>
        <ul>
          <li>La <a href="activeHome.php">página de inicio</a> tiene lo que hay que hacer hoy.</li>
          <li><a href="week.php">Tu semana</a> muestra qué pedir ahora, qué salió más, las entregas atrasadas y lo que no se vende.</li>
          <li><a href="inventoryReport.php">Informes</a> muestra lo que tienes, y lo que entró, salió y cambió en cualquier periodo. <b>Descargar PDF</b> guarda lo mismo.</li>
          <li><a href="activity.php">Quién hizo qué</a> (administradores) muestra los cambios en personas, pedidos, contactos, el mapa y las copias de seguridad.</li>
        </ul>
        <p>Las fechas y horas se muestran en tu zona horaria.</p>
      </section>

      <section class="topic" id="roles">
        <h2>Roles</h2>
        <p>Un administrador elige quién puede hacer qué en <a href="team.php">Equipo</a>. Un cambio vale desde ese momento.</p>
        <div class="sheet table-wrap" tabindex="0" role="group" aria-label="Qué puede hacer cada rol">
                <table class="data-table perm-table">
                    <thead><tr><th>Lo que puedes hacer</th><th>Administrador</th><th>Encargado</th><th>Personal</th><th>Operario</th><th>Solo lectura</th></tr></thead>
                    <tbody>
                        <tr><td>Ver el stock, el mapa y los pedidos</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="yes">Sí</td></tr>
                        <tr><td>Recibir, guardar, ajustar, recoger y contar</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="no">No</td></tr>
                        <tr><td>Agregar, cambiar y quitar artículos</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="no">No</td><td class="no">No</td></tr>
                        <tr><td>Hacer, cambiar y borrar pedidos de entrada</td><td class="yes">Todos</td><td class="yes">Todos</td><td class="yes">Los suyos</td><td class="no">No</td><td class="no">No</td></tr>
                        <tr><td>Abrir pedidos de entrada</td><td class="yes">Todos</td><td class="yes">Todos</td><td class="yes">Los suyos</td><td class="yes">Los suyos</td><td class="yes">Todos</td></tr>
                        <tr><td>Cambiar proveedores y clientes</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="no">No</td><td class="no">No</td></tr>
                        <tr><td>Enviar stock, cancelar listas de recolección, borrar envíos</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="no">No</td><td class="no">No</td><td class="no">No</td></tr>
                        <tr><td>Terminar un conteo, quitar o unir proveedores y clientes</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="no">No</td><td class="no">No</td><td class="no">No</td></tr>
                        <tr><td>Dibujar el mapa</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="no">No</td><td class="no">No</td><td class="no">No</td></tr>
                        <tr><td>Informes y PDF de lo enviado</td><td class="yes">Sí</td><td class="yes">Sí</td><td class="no">No</td><td class="no">No</td><td class="yes">Sí</td></tr>
                        <tr><td>El equipo, sus roles y contraseñas</td><td class="yes">Sí</td><td class="no">No</td><td class="no">No</td><td class="no">No</td><td class="no">No</td></tr>
                    </tbody>
                </table>
        </div>
      </section>

      <section class="topic" id="team">
        <h2>Equipo y cuenta</h2>
        <ul>
          <li><b>Agregar a alguien</b> (administradores): envíale el enlace y la contraseña del almacén desde <a href="team.php">Equipo</a>. Cuando se registre, elige su rol y déjale entrar.</li>
          <li><b>Olvidó su contraseña</b>, en la página del equipo, le da una nueva. Se muestra una vez.</li>
          <li><b>Quitar del equipo</b> le impide iniciar sesión. Su trabajo se queda, y puedes dejarle entrar otra vez.</li>
          <li><b>Inicio de sesión en dos pasos</b>, en <a href="account.php">Cuenta</a>, pide un código de una app de tu teléfono además de tu contraseña.</li>
          <li><b>Un código de recuperación</b> te deja entrar si olvidas tu contraseña. Crea uno, sobre todo si eres el único administrador.</li>
          <li><b>Copias de seguridad</b> (administradores): <a href="backup.php">descarga todo</a> en un archivo, o restáuralo. Guárdalo en privado, porque tiene los datos de tus clientes.</li>
          <li><b>Idioma:</b> cámbialo en <a href="account.php#language">Cuenta</a>.</li>
        </ul>
      </section>

      <section class="topic" id="problems">
        <h2>Problemas</h2>
        <ul>
          <li><b>«Este formulario caducó»:</b> la página estuvo abierta demasiado tiempo. Recárgala e inténtalo otra vez.</li>
          <li><b>«Demasiados intentos»:</b> el inicio de sesión falló demasiadas veces. Espera el tiempo que indica e inténtalo otra vez.</li>
          <li><b>Olvidaste tu contraseña:</b> pide una nueva a un administrador, o <a href="forgot.php">usa tu código de recuperación</a>.</li>
          <li><b>«Esperando a un administrador»:</b> alguien de tu almacén todavía tiene que dejarte entrar.</li>
          <li><b>Falta un botón de esta página:</b> tu rol no lo incluye. Mira Roles más arriba.</li>
          <li><b>Un archivo de Excel no se abre:</b> quítale la contraseña, o guárdalo como CSV y usa ese.</li>
          <li><b>La demostración está vacía:</b> se borró cuando cerraste sesión. <a href="actions/createDemoAccount.php">Empieza otra</a>.</li>
        </ul>
      </section>

