<?php
class ControllerExtensionShipinkApi extends Controller
{
    public function orders()
    {
        $json   = array();
        $status = $this->request->get['status'];
        $limit  = intval($this->request->get['limit']);
        $days   = $this->request->get['days'];
        $token  = $this->request->get['token'];
        if (isset($status) && !is_null($status)) {
            $status = $this->request->get['status'];
        } else {
            $status = "1,2,15";
        }
        
        if (empty($limit) || is_null($limit)) {
            $limit = null;
        } 
        
        $this->load->model('extension/shipink_order');
        $json = $this->model_extension_shipink_order->getOrdersByStatus($status, $days, $token, $limit);
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }
    
     public function ordersCount()
    {
        $json   = array();
        $status = $this->request->get['status'];
        $days   = $this->request->get['days'];
        $token  = $this->request->get['token'];
        if (isset($status) && !is_null($status)) {
            $status = $this->request->get['status'];
        }
        

        $this->load->model('extension/shipink_order');
        $json = $this->model_extension_shipink_order->getOrdersCount($status, $days, $token);
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }
    
    public function update()
    {

        $data = json_decode(file_get_contents('php://input'), true);
        $json             = array();
        $order_id         = $data['order_id'];
        $order_status_id  = $data['order_status_id'];
        $tracking_details = $data['tracking_details'];
        $notify           = $data['notify'] === 'true' ? true : false;
        $override         = $data['override'] === 'true' ? true : false;
        $token            = $data['token'];
        $this->load->model('extension/shipink_order');
        $json = $this->model_extension_shipink_order->updateOrder($order_id, $tracking_details, $order_status_id, $notify, $override, $token);
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    // One order for a refund coupon: its buyer, its lines and its totals.
    public function order()
    {
        $order_id = isset($this->request->get['order_id']) ? $this->request->get['order_id'] : '';
        $token    = isset($this->request->get['token']) ? $this->request->get['token'] : '';
        $this->load->model('extension/shipink_order');
        $this->answer($this->model_extension_shipink_order->getCouponOrder($order_id, $token));
    }

    // Adds a coupon, or answers the one the store already has under the code.
    public function coupon()
    {
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data)) {
            $data = array();
        }
        $token = isset($data['token']) ? $data['token'] : '';
        $this->load->model('extension/shipink_order');
        $this->answer($this->model_extension_shipink_order->saveCoupon($data, $token));
    }

    // A failure is {"error": {"Code", "Description"}} under its HTTP status.
    private function answer($json)
    {
        $statuses = array('400' => 'Bad Request', '401' => 'Unauthorized', '404' => 'Not Found', '409' => 'Conflict');
        if (isset($json['error']['Code']) && isset($statuses[$json['error']['Code']])) {
            $this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' ' . $json['error']['Code'] . ' ' . $statuses[$json['error']['Code']]);
        }
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }
}