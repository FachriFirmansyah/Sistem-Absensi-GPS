<?php
/**
 * C4.5 Decision Tree Algorithm implementation in PHP
 */
class C45 {
    private $data = [];
    private $attributes = [];
    private $targetClass = '';
    private $tree = null;
    private $rules = [];

    public function __construct($data, $attributes, $targetClass) {
        $this->data = $data;
        $this->attributes = $attributes;
        $this->targetClass = $targetClass;
    }

    public function run() {
        $this->tree = $this->buildTree($this->data, $this->attributes);
        $this->generateRules($this->tree);
        return $this->tree;
    }

    public function getTree() {
        return $this->tree;
    }

    public function getRules() {
        return $this->rules;
    }

    private function calculateEntropy($data) {
        $total = count($data);
        if ($total === 0) return 0;

        $classCounts = [];
        foreach ($data as $row) {
            $class = $row[$this->targetClass];
            if (!isset($classCounts[$class])) {
                $classCounts[$class] = 0;
            }
            $classCounts[$class]++;
        }

        $entropy = 0;
        foreach ($classCounts as $class => $count) {
            $p = $count / $total;
            if ($p > 0) {
                $entropy -= $p * log($p, 2);
            }
        }
        return $entropy;
    }

    private function calculateGainRatio($data, $attribute, $totalEntropy) {
        $total = count($data);
        if ($total === 0) return ['gain_ratio' => 0, 'gain' => 0, 'split_info' => 0];

        // Group data by attribute values
        $subsets = [];
        foreach ($data as $row) {
            $val = $row[$attribute];
            if (!isset($subsets[$val])) {
                $subsets[$val] = [];
            }
            $subsets[$val][] = $row;
        }

        $subsetEntropy = 0;
        $splitInfo = 0;

        foreach ($subsets as $val => $subset) {
            $subsetSize = count($subset);
            $p = $subsetSize / $total;
            $subsetEntropy += $p * $this->calculateEntropy($subset);
            if ($p > 0) {
                $splitInfo -= $p * log($p, 2);
            }
        }

        $gain = $totalEntropy - $subsetEntropy;
        
        // C4.5 uses Gain Ratio to prevent bias towards attributes with many values
        $gainRatio = 0;
        if ($splitInfo > 0) {
            $gainRatio = $gain / $splitInfo;
        }

        return [
            'gain_ratio' => $gainRatio,
            'gain' => $gain,
            'split_info' => $splitInfo
        ];
    }

    private function getMajorityClass($data) {
        $classCounts = [];
        foreach ($data as $row) {
            $class = $row[$this->targetClass];
            if (!isset($classCounts[$class])) {
                $classCounts[$class] = 0;
            }
            $classCounts[$class]++;
        }
        arsort($classCounts);
        return key($classCounts);
    }

    private function buildTree($data, $attributes) {
        // 1. If dataset is empty, return null
        if (empty($data)) {
            return null;
        }

        // 2. If all instances have the same class, return leaf node
        $firstRow = reset($data);
        $firstClass = $firstRow[$this->targetClass];
        $allSame = true;
        foreach ($data as $row) {
            if ($row[$this->targetClass] !== $firstClass) {
                $allSame = false;
                break;
            }
        }
        if ($allSame) {
            return [
                'type' => 'leaf',
                'class' => $firstClass,
                'count' => count($data)
            ];
        }

        // 3. If attributes list is empty, return leaf node with majority class
        if (empty($attributes)) {
            return [
                'type' => 'leaf',
                'class' => $this->getMajorityClass($data),
                'count' => count($data)
            ];
        }

        // 4. Calculate best attribute based on Gain Ratio
        $totalEntropy = $this->calculateEntropy($data);
        $bestAttribute = null;
        $maxGainRatio = -1;

        foreach ($attributes as $attr) {
            $stats = $this->calculateGainRatio($data, $attr, $totalEntropy);
            if ($stats['gain_ratio'] > $maxGainRatio) {
                $maxGainRatio = $stats['gain_ratio'];
                $bestAttribute = $attr;
            }
        }

        // If no gain ratio can be calculated or is 0, return majority leaf node
        if ($bestAttribute === null || $maxGainRatio <= 0) {
            return [
                'type' => 'leaf',
                'class' => $this->getMajorityClass($data),
                'count' => count($data)
            ];
        }

        // 5. Create decision node
        $node = [
            'type' => 'node',
            'attribute' => $bestAttribute,
            'branches' => []
        ];

        // Find all unique values of the best attribute in training dataset
        $values = [];
        foreach ($this->data as $row) {
            $values[$row[$bestAttribute]] = true;
        }
        $uniqueValues = array_keys($values);

        // Group active data by values
        $subsets = [];
        foreach ($data as $row) {
            $subsets[$row[$bestAttribute]][] = $row;
        }

        // Remove the best attribute from features list
        $remainingAttributes = array_values(array_diff($attributes, [$bestAttribute]));

        // Build branches
        foreach ($uniqueValues as $val) {
            if (isset($subsets[$val])) {
                $node['branches'][$val] = $this->buildTree($subsets[$val], $remainingAttributes);
            } else {
                // If a value of the attribute is not present in the current subset,
                // return a leaf node with the majority class of parent node
                $node['branches'][$val] = [
                    'type' => 'leaf',
                    'class' => $this->getMajorityClass($data),
                    'count' => 0
                ];
            }
        }

        return $node;
    }

    private function generateRules($node, $currentRule = []) {
        if ($node === null) return;

        if ($node['type'] === 'leaf') {
            $this->rules[] = [
                'conditions' => $currentRule,
                'class' => $node['class'],
                'count' => $node['count']
            ];
            return;
        }

        if ($node['type'] === 'node') {
            $attr = $node['attribute'];
            foreach ($node['branches'] as $val => $child) {
                $newRule = $currentRule;
                $newRule[$attr] = $val;
                $this->generateRules($child, $newRule);
            }
        }
    }

    public function classify($tree, $instance) {
        if ($tree === null) {
            return 'Unknown';
        }

        if ($tree['type'] === 'leaf') {
            return $tree['class'];
        }

        $attr = $tree['attribute'];
        if (isset($instance[$attr])) {
            $val = $instance[$attr];
            if (isset($tree['branches'][$val])) {
                return $this->classify($tree['branches'][$val], $instance);
            }
        }

        // If the attribute value is unknown in the branch, return majority classification
        // We find the branch with the most cases or default leaf if children are leaves
        foreach ($tree['branches'] as $branch) {
            if ($branch['type'] === 'leaf') {
                return $branch['class'];
            }
        }
        
        return 'Unknown';
    }

    // Helper to print visual tree hierarchy
    public function renderHTML($tree) {
        if ($tree === null) return '';

        if ($tree['type'] === 'leaf') {
            $color = 'bg-success';
            if ($tree['class'] === 'Kurang Disiplin') $color = 'bg-danger';
            if ($tree['class'] === 'Cukup Disiplin') $color = 'bg-warning text-dark';
            return '<div class="c45-leaf ' . $color . ' px-3 py-2 rounded text-white shadow-sm inline-block my-1">'
                . '<strong>Hasil:</strong> ' . htmlspecialchars($tree['class']) . ' <small class="opacity-75">(' . $tree['count'] . ' data)</small>'
                . '</div>';
        }

        $html = '<div class="c45-node card border-light my-2 shadow-sm">';
        $html .= '<div class="card-header bg-primary text-white py-2"><strong>Atribut:</strong> ' . htmlspecialchars($tree['attribute']) . '</div>';
        $html .= '<div class="card-body p-3">';
        $html .= '<ul class="list-group list-group-flush">';
        foreach ($tree['branches'] as $val => $child) {
            $html .= '<li class="list-group-item px-0 py-2 border-0">';
            $html .= '<span class="badge bg-secondary me-2 px-2 py-1.5 align-middle">Nilai: ' . htmlspecialchars($val) . ' &rarr;</span>';
            $html .= '<div class="ms-4 mt-2 border-start ps-3 border-secondary">' . $this->renderHTML($child) . '</div>';
            $html .= '</li>';
        }
        $html .= '</ul>';
        $html .= '</div>';
        $html .= '</div>';

        return $html;
    }
}
?>
