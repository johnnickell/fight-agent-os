"""Render the TASK scope adoption and SDK admission flow"""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Continue Build after an approved TASK scope commit\nExisting implementation · da5d58ae\n'
    'Dotted arrows show runtime steps, not automatic decisions',
    filename=str(Path(__file__).with_suffix('')), outformat='png', show=False, direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'fontsize': '16', 'pad': '0.24', 'ranksep': '0.65',
                'labelloc': 't', 'splines': 'spline'},
    node_attr={'fontname': 'DejaVu Sans', 'fontsize': '12', 'shape': 'box', 'style': 'rounded',
               'fixedsize': 'false', 'height': '0.55', 'labelloc': 'c', 'margin': '0.15'},
    edge_attr={'fontname': 'DejaVu Sans', 'fontsize': '10'},
):
    resume = Node('Resume the original Build · workflow-extension.ts', nodeid='resume')
    adopt = Node('Verify scope · repair-owner.mjs\nMatch decision to the exact TASK-only change\nRequire clean direct child on original branch', nodeid='adopt')
    choose = Node('Original coordinator chooses remaining work\nIndependent Review or Engineer', nodeid='choose')
    preflight = Node('Preflight · stages.mjs / history.mjs\nVerify candidate, scope and repair accounting', nodeid='preflight')
    admission = Node('SDK callback · stages.mjs\nRecheck exact branch, HEAD and adopted scope', nodeid='admission')
    worker = Node('Fresh bound SDK worker\nOutcome is not acceptance', nodeid='worker')
    retry = Node('Proven non-start · history.mjs / repair-owner.mjs\nVerify history and outcomes\nFirst Land can have successive refusals for different reasons', nodeid='retry')
    hold = Node('Hold affected stage\nPreserve work and reconcile the evidence', nodeid='hold')

    resume >> Edge(label='1. Read Git, original ledger and Pi history', style='dotted') >> adopt
    adopt >> Edge(label='2. Append adoption once, no debit', style='dotted') >> choose
    adopt >> Edge(label='Mismatch or unsettled work', style='dotted') >> hold
    choose >> Edge(label='3. Request stage, reserve repair if needed', style='dotted') >> preflight
    preflight >> Edge(label='4. Record dispatch; enter SDK hook', style='dotted') >> admission
    admission >> Edge(label='5a. Checks pass', style='dotted') >> worker
    admission >> Edge(label='5b. SDK settles before binding', style='dotted') >> retry
    preflight >> Edge(label='Preflight records a non-start', style='dotted') >> retry
    admission >> Edge(label='Start or effects uncertain', style='dotted') >> hold
    fresh = Node('Coordinator retries via step 3; recheck scope at steps 3 and 5\nSame role, candidate, repair flag, usage and limit', nodeid='fresh')
    retry >> Edge(label='6. Verify the correction and exact candidate', style='dotted') >> fresh
    retry >> Edge(label='Correction unverified', style='dotted') >> hold
