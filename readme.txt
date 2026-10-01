=== Cecabank GiveWP Plugin ===
Contributors: cecabank
Tags: cecabank, tpv, payments, gateway
Stable tag: 0.2.1
License: GNU General Public License v3.0
License URI: http://www.gnu.org/licenses/gpl-3.0.html

El plugin de Cecabank para GiveWP permite realizar cobros a tus clientes utilizando el TPV de Cecabank. Compatible con los formularios clásicos (shortcode) y con los formularios de bloques del Visual Form Builder (GiveWP 3.0+).

== Más información ==
Para tener más información de como instalar el plugin de Cecabank en GiveWP puede ver el manual de este plugin en la sección Ayuda y Recursos de la consola de Cecabank.

== Descripción ==
El plugin de Cecabank para GiveWP permite realizar cobros a tus clientes utilizando el TPV de Cecabank.

== Instalación ==
Puede descargar el plugin aquí: https://wordpress.org/plugins/cecabank-givewp/developers/.

= Instalación automática =

La instalación automática es la manera más sencilla de utilizar el plugin en WordPress. Para realizar la instalación
automática, entre a su panel de WordPress, acceda al menú de Plugins y de click en Agregar nuevo.

En el campo de búsqueda escriba \"Cecabank GiveWP Plugin\" y de click en Buscar Plugins. Una vez encontrado puede ver los detalles, valoración y
descruipción. Lo más importante, es que puede instalarlo dando click simplemente en \"Instalar ahora\".

= Instalación manual =

El método de instalación manual se refiere a descargar nuestro plugin y subirlo vía ftp a su servidor. WordPress codex tiene un artículo con [con las instrucciones de como hacerlo aquí](http://codex.wordpress.org/Managing_Plugins#Manual_Plugin_Installation).

= Actualización =

Automáticamente se realizarán las actualizaciones y funcionarán de manera normal; de todas formas, siempre asegúrese de realizar un backup a su sitio por si acaso.

= Uso =

Para utilizar el plugin usted necesita tener acceso a un TPV de Cecabank para poder obtener las credenciales.

== Screenshots ==

1. Plugin en el panel de WordPress. Debe dar click en Instalar ahora.
2. Página de configuración del plugin. Aquí puede manejar sus credenciales y opciones de visualización.
3. Vista del plugin en la pantalla de pago.

== Changelog ==

= 0.2.1 =
* Aviso en el admin de WordPress (en todas las páginas y al principio de los ajustes de la pasarela) cuando el comercio sigue configurado con la clave secreta antigua de 8 caracteres, con enlaces al Portal de Administración del TPV Virtual, al Boletín de Seguridad y al manual del plugin.

= 0.2.0 =
* Compatibilidad con los formularios de bloques de GiveWP 3.0+ (Visual Form Builder), incluyendo donaciones recurrentes, manteniendo el soporte de los formularios clásicos y de versiones antiguas de GiveWP.
* Las devoluciones desde el panel de donaciones se integran con el flujo nativo de GiveWP 3.0+ y se corrige un error que impedía completarlas en el flujo clásico.
* Corrección de un error fatal al editar formularios en PHP 8 (constante inexistente en el metabox).

= 0.1.1 =
* La firma de las notificaciones entrantes usa siempre SHA2.
