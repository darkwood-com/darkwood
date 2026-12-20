package main

import (
	"encoding/json"
	"os"
)

type Request struct {
	V, Id, Data *int64
	Op          string
}

func cpu(n int64) int64 {
	x := int64(1)
	for ; n > 0; n-- {
		x = (x*48271 + 17) % 1000000007
	}
	return x
}
func main() {
	d := json.NewDecoder(os.Stdin)
	e := json.NewEncoder(os.Stdout)
	for {
		var a Request
		if d.Decode(&a) != nil || a.V == nil || *a.V != 1 || a.Op != "cpu" || a.Data == nil || *a.Data < 0 || *a.Data > 100000000 {
			return
		}
		if e.Encode(map[string]any{"v": 1, "id": a.Id, "result": cpu(*a.Data), "error": nil}) != nil {
			return
		}
	}
}
