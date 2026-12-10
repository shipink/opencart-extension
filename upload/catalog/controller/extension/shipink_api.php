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
}