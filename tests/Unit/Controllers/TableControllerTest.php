<?php
/**
 * TableControllerTest
 * 
 * Tests para TableController
 */

namespace Tests\Unit\Controllers;

use Tests\TestCase;
use POS\Controllers\TableController;

class TableControllerTest extends TestCase
{
    private $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->controller = new TableController();
    }

    /**
     * @test
     * Test que TableController se instancia correctamente
     */
    public function test_controller_instantiation()
    {
        $this->assertInstanceOf(TableController::class, $this->controller);
    }

    /**
     * @test
     * Test que TableController hereda de BaseController
     */
    public function test_extends_base_controller()
    {
        $this->assertTrue(method_exists($this->controller, 'respond'));
        $this->assertTrue(method_exists($this->controller, 'respondError'));
        $this->assertTrue(method_exists($this->controller, 'validate'));
    }

    /**
     * @test
     * Test que existen métodos CRUD básicos
     */
    public function test_has_crud_methods()
    {
        $this->assertTrue(method_exists($this->controller, 'list'));
        $this->assertTrue(method_exists($this->controller, 'get'));
        $this->assertTrue(method_exists($this->controller, 'create'));
        $this->assertTrue(method_exists($this->controller, 'update'));
        $this->assertTrue(method_exists($this->controller, 'delete'));
    }

    /**
     * @test
     * Test que existen métodos específicos de mesas
     */
    public function test_has_table_specific_methods()
    {
        $this->assertTrue(method_exists($this->controller, 'switchTable'));
        $this->assertTrue(method_exists($this->controller, 'getStatus'));
        $this->assertTrue(method_exists($this->controller, 'verify'));
    }

    /**
     * @test
     * Test cambiar mesa de orden
     */
    public function test_switch_table_method_exists()
    {
        $reflection = new \ReflectionMethod($this->controller, 'switchTable');
        $this->assertTrue($reflection->isPublic());
    }

    /**
     * @test
     * Test verificar estado de mesa
     */
    public function test_verify_table_method_exists()
    {
        $reflection = new \ReflectionMethod($this->controller, 'verify');
        $this->assertTrue($reflection->isPublic());
    }

    /**
     * @test
     * Test obtener estado de mesa
     */
    public function test_get_status_method_exists()
    {
        $reflection = new \ReflectionMethod($this->controller, 'getStatus');
        $this->assertTrue($reflection->isPublic());
    }
}
?>
