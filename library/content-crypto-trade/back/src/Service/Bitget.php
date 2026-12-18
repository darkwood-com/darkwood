<?php

namespace App\Service;

class Bitget
{
    const POST = "POST";
    const GET = "GET";
    const websocketUrl = "wss://ws.bitget.com/mix/v1/stream";
    const restApiUrl = "https://api.bitget.com";
    const signType = "SHA256";

    public function __construct(
        private readonly string $apiSecret,
        private readonly string $apiKey,
        private readonly string $passphrase
    )
    {
    }

    public function getTickers($params): string|bool
    {
        return $this->doGet("/api/v2/mix/market/tickers", $params);
    }

    public function getTicker($params): string|bool
    {
        return $this->doGet("/api/v2/mix/market/ticker", $params);
    }

    public function getAccount($params): string|bool
    {
        return $this->doGet("/api/v2/mix/account/accounts", $params);
    }

    public function getPositions($params): string|bool
    {
        return $this->doGet("/api/v2/mix/position/all-position", $params);
    }

    public function placeOrder($params): string|bool
    {
        return $this->doPost("/api/v2/mix/order/place-order", $params);
    }

    public function setLeverage($params): string|bool
    {
        return $this->doPost("/api/v2/mix/account/set-leverage", $params);
    }

    public function doGet($url, $body): string|bool
    {
        $url = $url . self::buildGetParams($body);
//        print_r($url . " ======= url ======\n");
        $requestUrl = self::restApiUrl . $url;
        $headerArray = $this->getHead(self::GET, $url, null);
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $requestUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headerArray);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $output = curl_exec($ch);
        return $output;
    }

    public function doPost($url, $data): string|bool
    {
        $data = json_encode($data);
        $requestUrl = self::restApiUrl . $url;
        $headerArray = $this->getHead(self::POST, $url, $data);
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $requestUrl);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headerArray);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_TIMEOUT, 10);
        $output = curl_exec($curl);
        return $output;
    }

    public function getHead($method, $requestPath, $body): array
    {
        $timestamp = self::getTimestamp();
        $sign = self::getSign($timestamp, $method, $requestPath, $body, $this->apiSecret);
        if (static::signType === "RSA") {
            $sign = self::getSignByRSA($timestamp, $method, $requestPath, $body, $this->apiSecret);
        }

        $headerArray = [];
        $headerArray[0] = "Content-type:application/json;";
        $headerArray[1] = "ACCESS-KEY:" . $this->apiKey;
        $headerArray[2] = "ACCESS-SIGN:" . $sign;
        $headerArray[3] = "ACCESS-TIMESTAMP:" . (string)$timestamp;
        $headerArray[4] = "ACCESS-PASSPHRASE:" . $this->passphrase;
        return $headerArray;
    }

    public function buildGetParams($para): string
    {
        $arg = "";

        if ($para == null || $para == "") {
            return $arg;
        }

//        $x = 0;
//        foreach ($para as $key => $value) {
//            if ($value == "" || $value == null) {
//                continue;
//            }
//
//            $param = $key . "=" . $value;
//            if ($x == 0) {
//                $arg = "?" . $arg . $param;
//            } else {
//                $arg = $arg . "&" . $param;
//            }
//            $x = $x + 1;
//        }

        $arg = self::sort_data($para);
        if ($arg === '') {
            return "";
        }
        return "?".$arg;
    }

    public function sort_data($data): string{
        ksort($data);
        $result = [];
        foreach ($data as $key => $val) {
//            array_push($result, $key."=".urlencode($val));
            $result[] = $key."=".$val;
        }
        return join("&", $result);
    }

    public static function getSign($timestamp, $method, $requestPath, $body, $apiSecret): string
    {
        if ($body != null) {
            $message = (string)$timestamp . strtoupper($method) . $requestPath . (string)$body;
        } else {
            $message = (string)$timestamp . strtoupper($method) . $requestPath;
        }

        return base64_encode(hash_hmac('sha256', $message, $apiSecret, true));
    }

    public static function getSignByRSA($timestamp, $method, $requestPath, $body, $apiSecret):string
    {
        $rsaUtil = new RsaUtil(null, $apiSecret);
        if ($body != null) {
            $message = (string)$timestamp . strtoupper($method) . $requestPath . (string)$body;
        } else {
            $message = (string)$timestamp . strtoupper($method) . $requestPath;
        }

//        print_r("fuck rsa\n");
        print_r($rsaUtil->sign($message) . "\n");
        return $rsaUtil->sign($message);
    }

    // 获取IOS格式时间戳
    public static function getTimestamp(): int
    {
        return time() * 1000;
    }

    public static function printLog(string $msg, string $type): void
    {
        $time = date("Y-m-d H:i:s");
        print_r("[" . $time . "] [" . $type . "] " . $msg . "\n");
    }
}
