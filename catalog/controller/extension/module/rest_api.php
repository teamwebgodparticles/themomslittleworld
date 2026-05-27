<?php

class ControllerExtensionModuleRestApi extends Controller
{
    private $allowed_methods = ['GET', 'POST', 'PUT', 'DELETE'];
    private $errors = [];
    private $json = [];
    private $filters = [];
    private $methods = [
        'getOrders' => 'GET',
        'getProducts' => 'GET',
        'getOrderStatus' => 'GET',
        'update' => 'POST',
        'updateInventory' => 'POST',
        'updatePrice' => 'POST',
        'validate' => 'GET',
        'getProduct' => 'GET'
    ];

    public function __construct($registry)
    {
        parent::__construct($registry);
    }

    public function index()
    {
        $return = $this->authorize();
        if ($return) {
            $this->load->model('extension/module/rest_api');
            $this->load->model('extension/module/customdb');
            $this->dispatchAPI();
            if (count($this->errors) > 0) {
                $this->sendErrorResponse();
            } else {
                $this->sendJsonResponse();
            }
        } else {
            $this->sendErrorResponse();
        }
    }

    private function dispatchAPI()
    {
        $method = $this->request->server['REQUEST_METHOD'];
        if (!in_array($method, $this->allowed_methods)) {
            $this->response->addHeader('HTTP/1.1 404 Not Found');
            $this->response->setOutput("Request Method Not Allowed!");
        } else {
            $action = isset($this->request->get['action']) ? $this->request->get['action'] : '';
            if (empty($action)) {
                $this->response->addHeader('HTTP/1.1 400 Bad Request');
                $this->errors[] = "API action not specified";
            } else {
                $action_method = array_key_exists($action, $this->methods) ? $this->methods[$action] : '';
                if (!method_exists($this, $action)) {
                    $this->response->addHeader('HTTP/1.1 400 Bad Request');
                    $this->errors[] = "Invalid Function called..";
                } elseif ($action_method != $method) {
                    $this->response->addHeader('HTTP/1.1 405 Method Not Allowed');
                    $this->errors[] = "Method Not Allowed";
                } else {
                    if (isset($this->request->get['filters'])) {
                        if (is_array($this->request->get['filters'])) {
                            $this->filters = $this->request->get['filters'];
                        } elseif (is_string($this->request->get['filters'])) {
                            $this->filters = array_map('trim', explode(",", $this->request->get['filters']));
                        }
                    }
                    $this->$action();
                }
            }
        }
    }

    private function getOrders()
    {
        $this->load->model('account/order');
        $orders = $this->model_extension_module_rest_api->setFilters($this->filters)->getOrders();
        if (is_string($orders)) {
            $this->errors[] = $orders;
            return;
        }
        foreach ($orders as $key => $order) {
            $products = $this->model_extension_module_rest_api->getOrderProducts($order['order_id']);
            $totals = $this->model_account_order->getOrderTotals($order['order_id']);
            $orders[$key]['gift'] = 0;
            $orders[$key]['discount'] = 0;
            foreach ($totals as $total) {
                if ($total['code'] == 'shipping') {
                    $orders[$key]['shipping_charges'] = (float)$total['value'];
                }
                if ($total['code'] == 'sub_total') {
                    $orders[$key]['sub_total'] = (float)$total['value'];
                }
                if ($total['code'] == 'coupon') {
                    $orders[$key]['discount'] = (float)abs($total['value']);
                }
                if ($total['code'] == 'voucher') {
                    $orders[$key]['gift'] = (float)abs($total['value']);
                }
            }
            foreach ($products as $k => $product) {
                $products[$k]['options'] = $this->model_account_order->getOrderOptions($order['order_id'], $product['order_product_id']);
            }
            $attrib = $this->getProductAttribute($products);
            $orders[$key]['dimension'] = $attrib['dimensions'];
            $orders[$key]['weight'] = $attrib['weight'];
            $orders[$key]['products'] = $products;
        }
        $this->json = $orders;
    }

    private function getOrderStatus()
    {
        $this->loadAdminmodel('localisation/order_status');
        $status = $this->model_localisation_order_status->getOrderStatuses();
        $this->json['order_status'] = $status;
    }

    private function getProducts()
    {
        $products = $this->model_extension_module_rest_api->setFilters($this->filters)->getProducts();
        if (is_string($products)) {
            $this->errors[] = $products;
            return;
        }
        $currency = $this->config->get('config_currency');
        $this->loadAdminmodel('catalog/product');
        foreach ($products as $key => $product) {
            $products[$key]['options'] = $this->model_catalog_product->getProductOptions($product['product_id']);
            $products[$key]['image'] = $this->request->server['HTTPS'] ?
                $this->config->get('config_ssl') . 'image/' . $product['image'] :
                $this->config->get('config_url') . 'image/' . $product['image'];
            $products[$key]['currency'] = $currency;
            $products[$key]['url'] = $this->url->link('product/product', 'product_id=' . (int)$product['product_id']);
        }
        $this->json = $products;
    }

    private function getProduct()
    {
        if ($this->has('product_id')) {
            $currency = $this->config->get('config_currency');
            $this->loadAdminmodel('catalog/product');
            $product = $this->model_extension_module_rest_api->getProduct($this->get('product_id'));
            if (is_string($product)) {
                $this->errors[] = $product;
                return;
            }
            $product['options'] = $this->model_catalog_product->getProductOptions($product['product_id']);
            $product['image'] = $this->request->server['HTTPS'] ?
                $this->config->get('config_ssl') . 'image/' . $product['image'] :
                $this->config->get('config_url') . 'image/' . $product['image'];
            $product['currency'] = $currency;
            $product['url'] = $this->url->link('product/product', 'product_id=' . (int)$product['product_id']);
            $this->json = $product;
        } else {
            $this->errors[] = "Product ID Missing..!";
        }
    }

    public function update()
    {
        $function = $this->has('function') ? $this->get('function', true) : '';
        switch ($function) {
            case 'status':
                $this->updateStatus();
                break;
            case 'inventory':
                $this->updateInventory();
                break;
            case 'price':
                $this->updatePrice();
                break;
            default:
                $this->errors[] = 'Update Method Not defined..';
        }
    }

    public function updateStatus()
    {
        $this->load->model('checkout/order');
        if ($this->request()->has('order_id') && $this->request()->has('status_id')) {
            $comment = $this->getComment($this->get('status_id'));
            $this->model_checkout_order->addOrderHistory($this->request()->get('order_id'), $this->request()->get('status_id'), $comment, true, true);
            $this->json[] = "Order status updated";
        } else {
            $this->errors[] = "Order ID or Status Missing..";
        }
    }

    public function updateInventory()
    {
        if (isset($this->filter->product_id) && isset($this->filter->quantity)) {
            $type = isset($this->request->get['type']) ? $this->request->get['type'] : 'update';
            $this->changeProduct($this->filter->quantity, $type);
            $this->json[] = ['Product Quantity Updated'];
        } else {
            $this->errors[] = 'Error: Mandatory fields missing';
        }
    }

    public function updatePrice()
    {
        if (isset($this->filter->sku) && isset($this->request->get['price'])) {
            $this->model_extension_module_rest_api->updateProductPrice($this->request->get['price']);
            $this->json[] = ['Product Price Updated'];
        } else {
            $this->errors[] = 'Error: Mandatory Product fields missing';
        }
    }

    private function authorize()
    {
        // try {
            $publicHash = isset($this->request->server['HTTP_X_PUBLIC']) ? $this->request->server['HTTP_X_PUBLIC'] : '';
            if (!empty($publicHash)) {
                $contentHash = isset($this->request->server['HTTP_X_HASH']) ? $this->request->server['HTTP_X_HASH'] : '';
                $sql = "SELECT * FROM " . DB_PREFIX . "rest_api_token WHERE public_key = ?";
                $params = [$publicHash];
                $this->load->model('extension/module/customdb');
                $result = $this->model_extension_module_customdb->executeQuery($sql, $params);
                if (count($result) > 0) {
                    $privateHash = $result[0]['private_key'];
                    $hash = hash_hmac('sha256', $publicHash, $privateHash);
                    if ($hash === $contentHash) {
                        return true;
                    } else {
                        $this->response->addHeader('HTTP/1.1 401 Not Authorized');
                        $this->errors[] = "Unauthorized Access.. !";
                    }
                } else {
                    $this->response->addHeader('HTTP/1.1 401 Not Authorized');
                    $this->errors[] = "Invalid Public Key";
                }
            } else {
                $this->response->addHeader('HTTP/1.1 401 Not Authorized');
                $this->errors[] = "Unauthorized Access.. Public Hash Missing!";
            }
        // } catch (Exception $e) {
        //     $this->errors[] = $e->getMessage();
        // }
        return false;
    }

    public function sendErrorResponse()
    {
        $this->response->addHeader('Content-Type: application/json');
        $response = ['status' => 400, 'error' => $this->errors];
        $this->errors = [];
        $this->response->setOutput(json_encode($response));
    }

    public function sendJsonResponse()
    {
        $this->response->addHeader('Content-Type: application/json');
        $response = ['status' => 200, 'data' => $this->json];
        $this->json = [];
        $this->response->setOutput(json_encode($response));
    }

    public function loadAdminmodel($model)
    {
        $admin_dir = DIR_SYSTEM;
        $admin_dir = str_replace('system/', 'admin/', $admin_dir);
        $file = $admin_dir . 'model/' . $model . '.php';
        $class = 'Model' . preg_replace('/[^a-zA-Z0-9]/', '', $model);
        if (file_exists($file)) {
            include_once($file);
            $this->registry->set('model_' . str_replace('/', '_', $model), new $class($this->registry));
        } else {
            trigger_error('Error: Could not load model ' . $model . '!');
            exit();
        }
    }

    public function __get($name)
    {
        if ($name == 'filter') {
            return (object)$this->filters;
        }
        return parent::__get($name);
    }

    public function get($name, $value = true)
    {
        if (isset($this->filter->$name)) {
            return $value ? $this->filter->$name : true;
        }
        return false;
    }

    public function request()
    {
        return $this;
    }

    public function has($name)
    {
        return $this->get($name, false);
    }

    public function changeProduct($quantity, $type)
    {
        if (isset($quantity) && isset($type)) {
            unset($this->filters['quantity']);
            unset($this->filters['function']);
            $model = $this->model_extension_module_rest_api;
            switch ($type) {
                case 'add':
                    $model->setFilters($this->filters)->addProductQuantity($quantity);
                    break;
                case 'update':
                    $model->setFilters($this->filters)->updateProductQuantity($quantity);
                    break;
                case 'remove':
                    $model->setFilters($this->filters)->removeProductQuantity($quantity);
                    break;
                default:
                    $this->errors[] = 'Update Inventory type is missing';
            }
        } else {
            $this->errors[] = 'Product required information missing.';
        }
    }

    public function validate()
    {
        $this->json = ["status" => "valid"];
    }

    public function getComment($status_id)
    {
        $cmt = $this->has('comment') ? " :: " . $this->get('comment') : "";
        $status_id = (int)$status_id;
        switch ($status_id) {
            case 3:
                return "Order Shipped" . $cmt;
            case 5:
                return "Order Delivered" . $cmt;
            case 7:
                return "Order Cancelled" . $cmt;
            default:
                return $cmt;
        }
    }

    private function getProductAttribute($products)
    {
        $length = $width = $height = $weight = 0;
        foreach ($products as $product) {
            $product = $this->model_extension_module_rest_api->getProduct($product['product_id']);
            if (!is_string($product)) {
                $length += round($product['length'], 2);
                $width += round($product['width'], 2);
                $height += round($product['height'], 2);
                $weight += round($product['weight'], 2);
            }
        }
        return [
            'dimensions' => $length . "x" . $width . "x" . $height,
            'weight' => $weight
        ];
    }
}